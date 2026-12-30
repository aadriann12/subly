<?php

use App\Kernel;
use App\Service\{Database,Groups,Problem,Receipts,Rules,Supabase};
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

require dirname(__DIR__).'/vendor/autoload.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}

function uuid(): string
{
    return vsprintf('%s%s-%s-4%s-8%s-%s%s%s', array_map(
        fn ($i, $s) => in_array($i, [3,4]) ? substr($s, 1) : $s,
        range(0, 7),
        str_split(bin2hex(random_bytes(16)), 4)
    ));
}

function requestApi(string $method, string $path, int $expected, ?string $token = null, mixed $data = null, string $origin = 'https://subly.invalid'): array
{
    global $kernel;
    $request = Request::create($path, $method, [], [], [], [
        'HTTP_AUTHORIZATION' => 'Bearer '.$token,'HTTP_ORIGIN' => $origin,'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => is_string($data) ? 'application/octet-stream' : 'application/json'
    ], is_string($data) ? $data : ($data === null ? '' : json_encode($data)));
    try {
        $response = $kernel->handle($request, catch:false);
        $status = $response->getStatusCode();
    } catch (Throwable $e) {
        $status = Problem::status($e);
        if ($status !== $expected) {
            throw $e;
        }
        return [];
    }
    if ($status !== $expected) {
        throw new RuntimeException("$method $path expected $expected got $status");
    }
    if ($response->headers->get('Content-Type') === 'application/pdf') {
        return [
            $response->getContent(),
            $response->headers->get('Content-Disposition'),
            $response->headers->get('Content-Security-Policy'),
        ];
    }
    return json_decode($response->getContent(), true, 64, JSON_THROW_ON_ERROR);
}

$kernel = new Kernel('test', false);
$kernel->boot();
$c = $kernel->getContainer();
$requestTokens = [];
$objects = [];
$emails = [];
$logoutScopes = [];
$mock = new MockHttpClient(function ($method, $url, $opts) use (&$requestTokens, &$objects, &$emails, &$logoutScopes) {
    if (str_contains($url, '/storage/v1/object/')) {
        $key = basename($url);
        if ($method === 'POST') {
            $objects[$key] = $opts['body'];
        }
        return new MockResponse($method === 'GET' ? $objects[$key] : '{}');
    }
    if (str_contains($url, '/logout?')) {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        $logoutScopes[] = $q['scope'] ?? '';
        return new MockResponse('', ['http_code' => 204]);
    }
    if ($url === 'https://api.resend.com/emails') {
        $headers = $opts['normalized_headers'] ?? [];
        $idemHeader = $headers['idempotency-key'][0] ?? '';
        $idemKey = stripos($idemHeader, 'idempotency-key:') === 0 ? trim(substr($idemHeader, strlen('idempotency-key:'))) : trim($idemHeader);
        $rawBody = is_string($opts['body'] ?? null) ? $opts['body'] : '{}';
        $emails[] = [
            'method' => $method,
            'url' => $url,
            'idempotency_key' => $idemKey,
            'body' => json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR),
        ];
        return new MockResponse('{"id":"sim-email"}', ['http_code' => 200]);
    }
    $token = substr($opts['normalized_headers']['authorization'][0] ?? '', strlen('Authorization: Bearer '));
    if (!isset($requestTokens[$token])) {
        return new MockResponse('{}', ['http_code' => 401]);
    }
    return new MockResponse(json_encode($requestTokens[$token]));
});
$c->set(HttpClientInterface::class, $mock);
putenv('SUPABASE_URL=https://auth.invalid');
putenv('APP_URL=https://subly.invalid');
putenv('SUPABASE_PUBLISHABLE_KEY='.bin2hex(random_bytes(8)));
putenv('SUPABASE_SERVICE_ROLE_KEY='.bin2hex(random_bytes(8)));
putenv('CRON_SECRET='.bin2hex(random_bytes(16)));
foreach (['/session','/file','/fx','/data'] as $path) {
    requestApi('GET', $path, 401);
}
requestApi('POST', '/data', 401);
requestApi('DELETE', '/file', 401);
requestApi('GET', '/cron', 403);
check(true, 'Symfony kernel denies anonymous requests');
try {
    Receipts::sanitize('fake', false);
    throw new RuntimeException();
} catch (Problem $e) {
    check($e->getCode() === 409, 'file signature');
}

if (getenv('SC_LOCAL_DB') !== '1' || getenv('PGHOST') !== '127.0.0.1' || getenv('PGPORT') !== '55489') {
    throw new RuntimeException('Disposable local cluster only');
}
$dsn = 'pgsql:host=127.0.0.1;port=55489;dbname=postgres';
$root = new PDO($dsn, getenv('PGUSER'), getenv('PGPASSWORD'));
$root->query('select 1 from auth.sessions limit 1');
$db = $c->get(Database::class);
$pdo = new PDO($dsn, getenv('PGUSER'), getenv('PGPASSWORD'));
$guard = new ReflectionMethod(Database::class, 'assertRuntime');
try {
    $guard->invoke(null, $root);
    throw new RuntimeException('Privileged database role accepted');
} catch (Problem $e) {
    check($e->getCode() === 503, 'reject privileged connection');
}
$pdo->exec('set session authorization subly_runtime');
$guard->invoke(null, $pdo);
(new ReflectionProperty(Database::class, 'pdo'))->setValue($db, $pdo);
check($db->one('select current_user u')['u'] === 'subly_runtime', 'restricted connection');
try {
    $db->one('select * from sc.subscriptions');
    throw new RuntimeException();
} catch (PDOException $e) {
    check($e->getCode() === '42501', 'no direct ledger grant');
}

function requestApiObject(string $token): object
{
    global $kernel;
    $request = Request::create('/data', 'GET', [], [], [], [
        'HTTP_AUTHORIZATION'=>'Bearer '.$token, 'HTTP_ACCEPT'=>'application/json',
    ]);
    $response = $kernel->handle($request, catch:false);
    return json_decode($response->getContent(), false, 64, JSON_THROW_ON_ERROR);
}

function account(): array
{
    global $root,$requestTokens;
    $uid = uuid();
    $sid = uuid();
    $root->prepare("insert into auth.users(id,email,raw_app_meta_data) values(?,'qa@example.invalid','{\"provider\":\"google\"}')")->execute([$uid]);
    $root->prepare('insert into auth.sessions(id,user_id) values(?,?)')->execute([$sid,$uid]);
    $claims = ['sub' => $uid,'iss' => 'https://auth.invalid/auth/v1','aud' => 'authenticated','role' => 'authenticated',
        'exp' => time() + 1800,'session_id' => $sid,'amr' => [['method' => 'oauth']]];
    $token = 'fixture.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.fixture';
    $requestTokens[$token] = ['id' => $uid,'app_metadata' => ['provider' => 'google','providers' => ['google']],'email_confirmed_at' => gmdate('c')];
    return [$token,$uid,$sid];
}

[$a,$uid,$sid] = account();
[$b,$other] = account();
function writeOp(string $token, int $revision, string $op, array $payload = [], int $status = 200): array
{
    return requestApi('POST', '/data', $status, $token, compact('op', 'revision') + $payload);
}
function readBook(string $token): array
{
    return requestApi('GET', '/data', 200, $token);
}
try {
    requestApi('GET', '/data', 401, 'bad.token.here');
    requestApi('POST', '/data', 403, $a, [], 'https://foreign.invalid');
    writeOp($a, 0, 'save', ['uid' => $other], 400);
    putenv('APP_URL=https://subly.invalid/');
    try {
        requestApi('POST', '/data', 403, $a, [], 'https://foreign.invalid');
        writeOp($a, 0, 'save', ['uid' => $other], 400);
        check(true, 'APP_URL trailing slash accepts exact origin and rejects foreign origin');
    } finally {
        putenv('APP_URL=https://subly.invalid');
    }
    writeOp($b, 0, 'manage', ['action' => 'suspend','id' => $uid,'value' => true], 403);
    requestApi('GET', '/data?admin=1', 403, $a);
    $requestTokens[$b]['app_metadata']['provider'] = 'email';
    requestApi('GET', '/session', 401, $b);
    $requestTokens[$b]['app_metadata']['provider'] = 'google';
    $requestTokens[$b]['app_metadata']['providers'][] = 'email';
    requestApi('GET', '/session', 401, $b);
    $requestTokens[$b]['app_metadata']['providers'] = ['google'];
    $root->prepare("update auth.sessions set not_after = now() - interval '1 second' where id=?")->execute([$sid]);
    requestApi('GET', '/session', 401, $a);
    $root->prepare('update auth.sessions set not_after=null, user_id=? where id=?')->execute([$other,$sid]);
    requestApi('GET', '/data', 401, $a);
    $root->prepare('update auth.sessions set user_id=? where id=?')->execute([$uid,$sid]);
    check(true, 'origin, identity, linked providers, expired or foreign session and role rejected');
    $id = uuid();
    $zone = new DateTimeZone(readBook($a)['settings']['zone']);
    $day = (new DateTimeImmutable('now', $zone))->format('Y-m-d');
    $s = ['name' => 'Example','price' => '120','currency' => 'EUR','period' => 'year','start' => $day,'next' => $day,'state' => 'active','id' => $id];
    writeOp($a, 0, 'save', ['items' => [$s]]);
    writeOp($a, 0, 'delete', ['ids' => [$id]], 409);
    writeOp($b, 0, 'delete', ['ids' => [$id]]);
    $book = readBook($a);
    if ($out = getenv('SC_TEST_OUTPUT')) {
        file_put_contents($out.'/ledger.json', json_encode(requestApiObject($a), JSON_THROW_ON_ERROR));
        file_put_contents($out.'/other.json', json_encode(requestApiObject($b), JSON_THROW_ON_ERROR));
    }
    check($book['subscriptions'][0]['price'] === '120' && $book['revision'] === 1 && !readBook($b)['subscriptions'], 'reload, isolation, stale revision');
    $payment = ['id' => uuid(),'sub' => $id,'kind' => 'paid','date' => $day,'due' => $day,'currency' => 'EUR','amount' => '120','rates' => ['EUR' => '1'],'method' => '','category' => '','provider' => ''];
    writeOp($a, 1, 'payment', ['item' => $payment]);
    writeOp($a, 2, 'payment', ['item' => ['id' => uuid()] + $payment], 409);
    $refund = ['kind' => 'refund','amount' => '70','id' => uuid()] + $payment;
    writeOp($a, 2, 'payment', ['item' => $refund]);
    writeOp($a, 3, 'payment', ['item' => ['id' => uuid()] + $refund], 409);
    check(count(readBook($a)['payments']) === 2, 'payments and partial refunds');
    writeOp($a, 3, 'restore', ['item' => $book]);
    check(!readBook($a)['payments'], 'transactional restore');
    $file = uuid();
    $pdf = "%PDF-1.4\n%%EOF";
    requestApi('POST', "/file?id=$file&sub=$id", 403, $b, $pdf);
    foreach ([
        "%PDF-1.4\n/J#53 (test)\n%%EOF",
        "%PDF-1.4\n/URI (https://example.invalid)\n%%EOF",
        "%PDF-1.4\n/ObjStm 1 0 R\n%%EOF",
        "%PDF-1.4\n/SubmitForm <<>>\n%%EOF",
        "%PDF-9.0\n%%EOF",
    ] as $badPdf) {
        requestApi('POST', "/file?id=$file&sub=$id", 409, $a, $badPdf);
    }
    check(true, 'PDF sanitization rejects forbidden tokens and invalid header');
    requestApi('POST', "/file?id=$file&sub=$id", 200, $a, $pdf);
    requestApi('GET', "/file?id=$file", 403, $b);
    requestApi('DELETE', "/file?id=$file", 403, $b);
    [$download,$disposition,$csp] = requestApi('GET', "/file?id=$file", 200, $a);
    check($download === $pdf && str_starts_with($disposition, 'attachment') && $csp === "default-src 'none'; sandbox", 'private download, disposition and CSP sandbox');
    writeOp($a, 4, 'restore', ['item' => ['subscriptions' => []] + $book], 409);
    requestApi('DELETE', "/file?id=$file", 200, $a);
    $audit = $root->prepare("select action from sc.audit_logs where actor=? and action in ('file.upload','file.delete') order by id");
    $audit->execute([$uid]);
    check($audit->fetchAll(PDO::FETCH_COLUMN) === ['file.upload', 'file.delete'], 'audit_logs records file.upload and file.delete');
    check(!readBook($a)['attachments'], 'restore preserves files until explicit deletion');
    writeOp($a, 4, 'group', ['item' => ['op' => 'create','name' => 'QA']]);
    $gid = readBook($a)['groups'][0]['id'];
    $invite = writeOp($a, 5, 'group', ['item' => ['op' => 'invite','gid' => $gid]]);
    check((bool)preg_match('/^[a-f0-9]{64}$/D', $invite['token'] ?? ''), 'invite token is 64-char lowercase hex');
    $invRow = $root->prepare('select count(*) from sc.group_invitations where token=?');
    $invRow->execute([$invite['token']]);
    $invHash = $root->prepare('select count(*) from sc.group_invitations where token=?');
    $invHash->execute([hash('sha256', $invite['token'])]);
    check((int)$invRow->fetchColumn() === 0 && (int)$invHash->fetchColumn() === 1, 'only SHA-256 hash stored for invitation token');
    $join = ['item' => ['op' => 'accept','token' => $invite['token']]];
    writeOp($b, 1, 'group', $join);
    writeOp($b, 2, 'group', $join, 409);
    $share = ['item' => ['op' => 'share','name' => 'QA','amount' => 501,'currency' => 'EUR','gid' => $gid]];
    writeOp($b, 2, 'group', $share, 403);
    writeOp($a, 6, 'group', $share);
    check(array_sum(readBook($b)['shared_subscriptions'][0]['shares']) === 501, 'invite once and cent split');
    $root->prepare("insert into sc.user_roles values(?,'admin')")->execute([$other]);
    $admin = requestApi('GET', '/data?admin=1', 200, $b);
    check(!$admin['subscriptions'] && $admin['stats']['services'] === '1', 'admin aggregates without private data');
    writeOp($b, 2, 'manage', ['action' => 'suspend','id' => $uid,'value' => true]);
    requestApi('GET', '/data', 403, $a);
    writeOp($b, 3, 'manage', ['action' => 'suspend','id' => $uid,'value' => false]);
    $root->exec("insert into sc.exchange_rates values(current_date,'{\"EUR\":\"1\"}') on conflict do nothing");
    requestApi('GET', '/fx', 200, $a);
    requestApi('GET', '/cron', 200, getenv('CRON_SECRET'));
    requestApi('GET', '/cron', 200, getenv('CRON_SECRET'));
    check(count(readBook($a)['notifications']) === 1, 'daily reminder deduplication');
    writeOp($a, 7, 'settings', ['item' => ['budget' => '100'] + $book['settings']]);
    writeOp($a, 8, 'decision', ['item' => ['id' => uuid(),'action' => 'later','until' => $day,'key' => 'example']]);
    writeOp($a, 9, 'budget', ['item' => ['id' => uuid(),'category' => 'Books','amount' => '10','date' => $day]]);
    writeOp($a, 10, 'method', ['item' => ['id' => uuid(),'type' => 'local','name' => 'Example','bank' => '','color' => '#012345','last' => '','expiry' => '']]);
    $updated = readBook($a);
    if ($out) {
        file_put_contents($out.'/updated.json', json_encode(requestApiObject($a), JSON_THROW_ON_ERROR));
    }
    check(count($updated['budgets']) === 2 && count($updated['payment_methods']) === 1 && count($updated['savings_recommendations']) === 1,'settings, budget history, payment methods and savings');
    $duration = [];
    for ($i = 0;$i < 6;++$i) {
        $start = hrtime(true);
        readBook($a);
        $duration[] = (hrtime(true) - $start) / 1000000;
    }
    echo 'Repeated GET /data in ms, mock Auth + local PostgreSQL '.json_encode(array_map('round',$duration))."\n";

    // --- Extended checks (run after contract.test.ts snapshots are saved) ---
    $extraUsers = [];
    $revs = [$a => 11, $b => 4];
    $newAccount = function () use (&$extraUsers, &$revs): array {
        [$tok, $id, $s] = account();
        $extraUsers[] = $id;
        $revs[$tok] = 0;
        return [$tok, $id, $s];
    };
    $step = function (string $tok, string $op, array $payload = [], int $status = 200) use (&$revs): array {
        $res = writeOp($tok, $revs[$tok], $op, $payload, $status);
        if ($status === 200 && !in_array($op, ['logout', 'others', 'erase'], true)) {
            $revs[$tok]++;
        }
        return $res;
    };

    // 1. Deterministic full catalog order & byte size/latency check.
    $catalogPath = dirname(__DIR__, 2).'/lib/catalog.json';
    $expectedCatalog = json_decode((string)file_get_contents($catalogPath), true, 64, JSON_THROW_ON_ERROR);
    $catStart = hrtime(true);
    $catReq = Request::create('/data', 'GET', [], [], [], [
        'HTTP_AUTHORIZATION' => 'Bearer '.$a, 'HTTP_ACCEPT' => 'application/json',
    ]);
    $catResp = $kernel->handle($catReq, catch:false);
    $catMs = (hrtime(true) - $catStart) / 1000000;
    $catRaw = $catResp->getContent();
    $catData = json_decode($catRaw, true, 64, JSON_THROW_ON_ERROR);
    $actualCatalog = array_map(
        static fn (array $r): array => ['name' => $r['name'], 'domain' => $r['domain'], 'category' => $r['category']],
        $catData['providers']
    );
    check(
        count($actualCatalog) === count($expectedCatalog) && $actualCatalog === $expectedCatalog,
        'GET /data catalog matches lib/catalog.json count and exact C-collate order'
    );
    echo sprintf("GET /data full catalog (%d providers): %d bytes in %.2f ms\n", count($actualCatalog), strlen($catRaw), $catMs);

    // 2. Minimal onboarding save, reload persistence, and resuming.
    [$cTok, $cUid] = $newAccount();
    [$dTok, $dUid] = $newAccount();
    [$eTok, $eUid] = $newAccount();
    [$mTok, $mUid] = $newAccount();

    $step($dTok, 'settings', ['item' => ['done' => true, 'currency' => 'USD', 'lang' => 'en', 'zone' => 'America/Los_Angeles']]);
    $dAfterOnboard = readBook($dTok);
    check(
        $dAfterOnboard['settings']['done'] === true
        && $dAfterOnboard['settings']['currency'] === 'USD'
        && $dAfterOnboard['settings']['lang'] === 'en'
        && $dAfterOnboard['settings']['zone'] === 'America/Los_Angeles',
        'minimal onboarding persists across reload'
    );
    $step($dTok, 'settings', ['item' => ['name' => 'Resumed', 'budget' => '75'] + $dAfterOnboard['settings']]);
    $dResumed = readBook($dTok);
    check($dResumed['settings']['name'] === 'Resumed' && $dResumed['settings']['budget'] === '75' && $dResumed['settings']['lang'] === 'en', 'onboarding resume updates cleanly');

    // 3. Custom private service, catalog service, decimal normalization, states, duplicates, stale revision.
    $providersBefore = count(readBook($dTok)['providers']);
    $dDay = (new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles')))->format('Y-m-d');
    $customSubId = uuid();
    $catalogSubId = uuid();
    $catalogSubDupId = uuid();
    $zeroSubId = uuid();
    $firstCatName = $expectedCatalog[0]['name'];
    $customSub = [
        'id' => $customSubId, 'name' => 'Mi Servicio Privado Local', 'price' => '19,99', 'currency' => 'USD',
        'period' => 'monthly', 'state' => 'active', 'start' => $dDay, 'next' => $dDay,
    ];
    $catSub1 = [
        'id' => $catalogSubId, 'name' => $firstCatName, 'provider' => $firstCatName, 'price' => '9.99', 'currency' => 'USD',
        'period' => 'monthly', 'state' => 'active', 'start' => $dDay, 'next' => $dDay,
    ];
    $catSub2 = ['id' => $catalogSubDupId] + $catSub1;
    $zeroSub = [
        'id' => $zeroSubId, 'name' => 'Free Tier Tracker', 'price' => '0', 'currency' => 'USD',
        'period' => 'monthly', 'state' => 'active', 'start' => $dDay, 'next' => $dDay,
    ];
    // Invalid decimal rejected 400.
    $step($dTok, 'save', ['items' => [['id' => uuid(), 'name' => 'Bad Decimal', 'price' => '1,234.56', 'currency' => 'USD', 'period' => 'monthly', 'state' => 'active', 'start' => $dDay, 'next' => $dDay]]], 400);
    // Duplicate ID in same save batch rejected 409.
    $step($dTok, 'save', ['items' => [$customSub, $customSub]], 409);
    // Save custom private, two legitimate subs for same catalog service, and zero-price sub.
    $step($dTok, 'save', ['items' => [$customSub, $catSub1, $catSub2, $zeroSub]]);
    // Stale revision rejected 409.
    writeOp($dTok, $revs[$dTok] - 1, 'delete', ['ids' => [$zeroSubId]], 409);
    $dBook = readBook($dTok);
    $byId = [];
    foreach ($dBook['subscriptions'] as $row) {
        $byId[$row['id']] = $row;
    }
    check($byId[$customSubId]['price'] === '19.99', 'comma decimal normalized to dot decimal');
    check($byId[$zeroSubId]['price'] === '0', 'zero price allowed');
    check(isset($byId[$catalogSubId], $byId[$catalogSubDupId]), 'two legitimate subscriptions for same service allowed');
    check(count($dBook['providers']) === $providersBefore, 'custom private service not added to sc.providers');
    $bNames = array_column(readBook($b)['subscriptions'], 'name');
    $cNames = array_column(readBook($cTok)['subscriptions'], 'name');
    check(!in_array('Mi Servicio Privado Local', $bNames, true) && !in_array('Mi Servicio Privado Local', $cNames, true), 'custom private service invisible to other accounts');
    // Pause, cancel, archive, reactivate.
    $step($dTok, 'save', ['items' => [['state' => 'paused'] + $byId[$customSubId]]]);
    $step($dTok, 'save', ['items' => [['state' => 'cancelled'] + $byId[$customSubId]]]);
    $step($dTok, 'save', ['items' => [['archived' => true, 'state' => 'cancelled'] + $byId[$customSubId]]]);
    $step($dTok, 'save', ['items' => [['archived' => false, 'state' => 'active'] + $byId[$customSubId]]]);
    $reloadedCustom = array_values(array_filter(readBook($dTok)['subscriptions'], static fn ($x) => $x['id'] === $customSubId))[0];
    check($reloadedCustom['state'] === 'active' && $reloadedCustom['archived'] === false, 'pause, cancel, archive and reactivate persist');

    // 4. Full groups lifecycle: D owner, B member (also admin), E member, C permanent outsider.
    $step($dTok, 'group', ['item' => ['op' => 'create', 'name' => '   ']], 400);
    $step($dTok, 'group', ['item' => ['op' => 'create', 'name' => 'Hogar QA']]);
    $dGroups = readBook($dTok)['groups'];
    $g2 = $dGroups[0]['id'];

    // Malformed invite token rejected 400.
    $step($b, 'group', ['item' => ['op' => 'accept', 'token' => str_repeat('Z', 64)]], 400);

    // Reject flow consumes token.
    $rejTok = $step($dTok, 'group', ['item' => ['op' => 'invite', 'gid' => $g2]])['token'];
    $step($cTok, 'group', ['item' => ['op' => 'reject', 'token' => $rejTok]]);
    $step($cTok, 'group', ['item' => ['op' => 'accept', 'token' => $rejTok]], 409);

    // Expired invite returns 409.
    $expTok = $step($dTok, 'group', ['item' => ['op' => 'invite', 'gid' => $g2]])['token'];
    $root->prepare("update sc.group_invitations set expires = now() - interval '1 second' where token=?")->execute([hash('sha256', $expTok)]);
    $step($cTok, 'group', ['item' => ['op' => 'accept', 'token' => $expTok]], 409);

    // Owner revoke (specific token and revoke-all).
    $revTok = $step($dTok, 'group', ['item' => ['op' => 'invite', 'gid' => $g2]])['token'];
    $step($cTok, 'group', ['item' => ['op' => 'revoke', 'gid' => $g2, 'token' => $revTok]], 403);
    $step($dTok, 'group', ['item' => ['op' => 'revoke', 'gid' => $g2, 'token' => $revTok]]);
    $step($dTok, 'group', ['item' => ['op' => 'revoke', 'gid' => $g2, 'token' => $revTok]], 409);
    $step($cTok, 'group', ['item' => ['op' => 'accept', 'token' => $revTok]], 409);
    $revAllTok = $step($dTok, 'group', ['item' => ['op' => 'invite', 'gid' => $g2]])['token'];
    $step($dTok, 'group', ['item' => ['op' => 'revoke', 'gid' => $g2]]);
    $step($cTok, 'group', ['item' => ['op' => 'accept', 'token' => $revAllTok]], 409);
    check(true, 'group invite reject, expired, and owner revoke (single + all)');

    // Concurrent double accept across two separate PHP/PostgreSQL connections.
    $raceTok = $step($dTok, 'group', ['item' => ['op' => 'invite', 'gid' => $g2]])['token'];
    $childCode = <<<'PHP'
require 'runtime/vendor/autoload.php';
$dsn = 'pgsql:host=127.0.0.1;port=55489;dbname=postgres';
$pdo = new PDO($dsn, getenv('PGUSER'), getenv('PGPASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('set session authorization subly_runtime');
$db = new App\Service\Database();
(new ReflectionProperty(App\Service\Database::class, 'pdo'))->setValue($db, $pdo);
$groups = new App\Service\Groups($db, new App\Service\Rules(getcwd().'/runtime'));
try {
    $db->transaction(fn () => $groups->execute($argv[1], ['op' => 'accept', 'token' => $argv[2]]));
    echo json_encode(['status' => 200]);
} catch (Throwable $e) {
    echo json_encode(['status' => App\Service\Problem::status($e)]);
}
PHP;
    $childEnv = ['PGUSER' => getenv('PGUSER'), 'PGPASSWORD' => getenv('PGPASSWORD'), 'PATH' => getenv('PATH')];
    $p1 = new Process(['php', '-r', $childCode, $other, $raceTok], dirname(__DIR__, 2), $childEnv);
    $p2 = new Process(['php', '-r', $childCode, $eUid, $raceTok], dirname(__DIR__, 2), $childEnv);
    $p1->start();
    $p2->start();
    $p1->wait();
    $p2->wait();
    if (!$p1->isSuccessful() || !$p2->isSuccessful()) {
        throw new RuntimeException('Concurrent accept child failed: '.$p1->getErrorOutput().' | '.$p2->getErrorOutput());
    }
    $r1 = json_decode($p1->getOutput(), true, 16, JSON_THROW_ON_ERROR);
    $r2 = json_decode($p2->getOutput(), true, 16, JSON_THROW_ON_ERROR);
    $statuses = [$r1['status'], $r2['status']];
    sort($statuses);
    check($statuses === [200, 409], 'concurrent double accept across 2 PDO connections yields exactly one 200 and one 409');

    // Join the remaining member so D, B, E are all members while C remains outsider.
    $join2 = $step($dTok, 'group', ['item' => ['op' => 'invite', 'gid' => $g2]])['token'];
    $winnerIsB = $r1['status'] === 200;
    $step($winnerIsB ? $eTok : $b, 'group', ['item' => ['op' => 'accept', 'token' => $join2]]);

    // Outsider C denied on every group operation.
    foreach ([
        ['op' => 'invite', 'gid' => $g2],
        ['op' => 'revoke', 'gid' => $g2],
        ['op' => 'share', 'gid' => $g2, 'name' => 'X', 'amount' => 100, 'currency' => 'EUR'],
        ['op' => 'notify', 'gid' => $g2, 'member' => $other],
        ['op' => 'remove', 'gid' => $g2, 'member' => $other],
        ['op' => 'delete', 'gid' => $g2],
    ] as $outsiderCmd) {
        $step($cTok, 'group', ['item' => $outsiderCmd], 403);
    }

    // Equal splits: 1000/3 = 334+333+333 and 2/3 = 1+1+0.
    $share1000Id = uuid();
    $share2Id = uuid();
    $step($dTok, 'group', ['item' => ['op' => 'share', 'id' => $share1000Id, 'gid' => $g2, 'name' => 'Plan 1000', 'amount' => 1000, 'currency' => 'EUR']]);
    $step($dTok, 'group', ['item' => ['op' => 'share', 'id' => $share2Id, 'gid' => $g2, 'name' => 'Tiny Split', 'amount' => 2, 'currency' => 'EUR']]);
    $g2Shares = array_values(array_filter(readBook($dTok)['shared_subscriptions'], static fn ($s) => $s['gid'] === $g2));
    $s1000 = array_values(array_filter($g2Shares, static fn ($s) => $s['id'] === $share1000Id))[0];
    $s2 = array_values(array_filter($g2Shares, static fn ($s) => $s['id'] === $share2Id))[0];
    $vals1000 = array_values($s1000['shares']);
    rsort($vals1000);
    $vals2 = array_values($s2['shares']);
    rsort($vals2);
    check($vals1000 === [334, 333, 333], 'equal split 1000 cents across 3 members is 334+333+333');
    check($vals2 === [1, 1, 0], 'equal split 2 cents across 3 members is 1+1+0');

    // Duplicate share ID rejected 409.
    $step($dTok, 'group', ['item' => ['op' => 'share', 'id' => $share2Id, 'gid' => $g2, 'name' => 'Dup', 'amount' => 2, 'currency' => 'EUR']], 409);

    // Optional private sub link: owned by D succeeds and NEVER exposed in shared_subscriptions; foreign sub rejected 403.
    $linkedShareId = uuid();
    $customSplit = [$dUid => 300, $other => 200, $eUid => 0];
    $bSubId = uuid();
    $step($b, 'save', ['items' => [['id' => $bSubId, 'name' => 'B Private', 'price' => '5', 'currency' => 'EUR', 'period' => 'monthly', 'state' => 'active', 'start' => $day, 'next' => $day]]]);
    $step($dTok, 'group', ['item' => ['op' => 'share', 'id' => uuid(), 'gid' => $g2, 'name' => 'Foreign Link', 'amount' => 500, 'currency' => 'EUR', 'shares' => $customSplit, 'sub' => $bSubId]], 403);
    $step($dTok, 'group', ['item' => ['op' => 'share', 'id' => $linkedShareId, 'gid' => $g2, 'name' => 'Custom Split Linked', 'amount' => 500, 'currency' => 'EUR', 'shares' => $customSplit, 'sub' => $customSubId]]);
    // Linking same sub twice to same group rejected 409.
    $step($dTok, 'group', ['item' => ['op' => 'share', 'id' => uuid(), 'gid' => $g2, 'name' => 'Dup Link', 'amount' => 500, 'currency' => 'EUR', 'shares' => $customSplit, 'sub' => $customSubId]], 409);
    $linkStmt = $root->prepare('select count(*) from sc.shared_subscription_links where uid=? and share=? and gid=? and sub=?');
    $linkStmt->execute([$dUid, $linkedShareId, $g2, $customSubId]);
    check((int)$linkStmt->fetchColumn() === 1, 'optional private sub link persisted under owner');
    foreach ([$dTok, $b, $eTok] as $viewer) {
        $seen = array_values(array_filter(readBook($viewer)['shared_subscriptions'], static fn ($s) => $s['id'] === $linkedShareId))[0];
        check(!array_key_exists('sub', $seen), 'shared_subscriptions never exposes private sub id');
    }

    // Partial pay, exact remainder, overpayment 409, zero-share member 409, outsider 403, duplicate contribution id 409.
    $payId1 = uuid();
    $step($dTok, 'group', ['item' => ['op' => 'pay', 'id' => $payId1, 'gid' => $g2, 'share' => $linkedShareId, 'member' => $other, 'amount' => 120]]);
    $step($dTok, 'group', ['item' => ['op' => 'pay', 'id' => $payId1, 'gid' => $g2, 'share' => $linkedShareId, 'member' => $other, 'amount' => 10]], 409);
    $step($dTok, 'group', ['item' => ['op' => 'pay', 'gid' => $g2, 'share' => $linkedShareId, 'member' => $other, 'amount' => 80]]);
    $step($dTok, 'group', ['item' => ['op' => 'pay', 'gid' => $g2, 'share' => $linkedShareId, 'member' => $other, 'amount' => 1]], 409);
    $step($dTok, 'group', ['item' => ['op' => 'pay', 'gid' => $g2, 'share' => $linkedShareId, 'member' => $eUid, 'amount' => 1]], 409);
    $step($dTok, 'group', ['item' => ['op' => 'pay', 'gid' => $g2, 'share' => $linkedShareId, 'member' => $cUid, 'amount' => 1]], 403);
    check(true, 'partial pay, overpayment 409, zero-share 409, outsider 403, duplicate contribution id 409');

    // Notify valid member vs outsider.
    $bNotifBefore = count(readBook($b)['notifications']);
    $step($dTok, 'group', ['item' => ['op' => 'notify', 'gid' => $g2, 'member' => $other]]);
    $step($dTok, 'group', ['item' => ['op' => 'notify', 'gid' => $g2, 'member' => $cUid]], 403);
    check(count(readBook($b)['notifications']) === $bNotifBefore + 1, 'notify reaches valid member only');

    // Owner cannot remove self (409); removing B immediately revokes access.
    $step($dTok, 'group', ['item' => ['op' => 'remove', 'gid' => $g2, 'member' => $dUid]], 409);
    $step($dTok, 'group', ['item' => ['op' => 'remove', 'gid' => $g2, 'member' => $other]]);
    check(!in_array($g2, array_column(readBook($b)['groups'], 'id'), true), 'removed member immediately loses group visibility');
    $step($b, 'group', ['item' => ['op' => 'remove', 'gid' => $g2, 'member' => $eUid]], 403);

    // Delete cascades cleanly.
    $step($dTok, 'group', ['item' => ['op' => 'delete', 'gid' => $g2]]);
    $leftLinks = $root->prepare('select count(*) from sc.shared_subscription_links where gid=?');
    $leftLinks->execute([$g2]);
    $leftShares = $root->prepare('select count(*) from sc.shared_subscriptions where gid=?');
    $leftShares->execute([$g2]);
    check((int)$leftLinks->fetchColumn() === 0 && (int)$leftShares->fetchColumn() === 0, 'group delete cascades shares and private links');

    // 5. Simulated email delivery via MockHttpClient, timezone-aware notice date, and cron retry deduplication.
    $mZone = 'Pacific/Auckland';
    $mDay = (new DateTimeImmutable('now', new DateTimeZone($mZone)))->format('Y-m-d');
    $step($mTok, 'settings', ['item' => ['email' => true, 'currency' => 'EUR', 'lang' => 'es', 'zone' => $mZone, 'days' => '0'] + readBook($mTok)['settings']]);
    $step($mTok, 'save', ['items' => [['id' => uuid(), 'name' => 'Aviso Email QA', 'price' => '15', 'currency' => 'EUR', 'period' => 'monthly', 'state' => 'active', 'start' => $mDay, 'next' => $mDay]]]);
    $prevResend = getenv('RESEND_API_KEY');
    $prevFrom = getenv('MAIL_FROM');
    putenv('RESEND_API_KEY=re_test_synthetic');
    putenv('MAIL_FROM=no-reply@subly.invalid');
    try {
        $emails = [];
        $cron1 = requestApi('GET', '/cron', 200, getenv('CRON_SECRET'));
        $emailsAfter1 = count($emails);
        $mNotifsAfter1 = readBook($mTok)['notifications'];
        check(
            $cron1['errors'] === 0 && $emailsAfter1 >= 1
            && $emails[0]['method'] === 'POST'
            && (bool)preg_match('/^[a-f0-9]{64}$/D', $emails[0]['idempotency_key']),
            'simulated Resend email delivery sends POST with 64-hex Idempotency-Key'
        );
        check(
            count($mNotifsAfter1) >= 1 && $mNotifsAfter1[0]['data']['date'] === $mDay,
            'timezone-aware notice date matches user zone'
        );
        requestApi('GET', '/cron', 200, getenv('CRON_SECRET'));
        check(
            count($emails) === $emailsAfter1 && count(readBook($mTok)['notifications']) === count($mNotifsAfter1),
            'second /cron sends 0 duplicate emails and creates 0 duplicate notifications'
        );
    } finally {
        putenv($prevResend === false ? 'RESEND_API_KEY' : 'RESEND_API_KEY='.$prevResend);
        putenv($prevFrom === false ? 'MAIL_FROM' : 'MAIL_FROM='.$prevFrom);
    }

    // 6. others revocation vs logout scopes.
    $logoutScopes = [];
    $step($eTok, 'others');
    writeOp($a, 11, 'logout');
    check($logoutScopes === ['others', 'local'], 'others revokes other sessions and logout revokes local session');
    $root->prepare('delete from auth.sessions where id=?')->execute([$sid]);
    requestApi('GET', '/session', 401, $a);
    check(true, 'revoked session denied after simulated logout');

    // 7. Supabase::databaseFailure() fixed labels and PGSSLROOTCERT path validation.
    $failMethod = new ReflectionMethod(Supabase::class, 'databaseFailure');
    $sentinel = 'SUPER_SECRET_SENTINEL_123';
    $cases = [
        [new Problem(503), 'database_config_or_role'],
        [new RuntimeException($sentinel), 'database_runtime'],
        [new PDOException("FATAL: password authentication failed for user $sentinel"), 'database_password'],
        [new PDOException("FATAL: Tenant or user not found $sentinel"), 'database_pool_user'],
        [new PDOException("SSL error: certificate verify failed $sentinel"), 'database_tls'],
        [new PDOException("could not translate host name $sentinel.db"), 'database_dns'],
        [new PDOException("connection timed out $sentinel"), 'database_timeout'],
        [new PDOException("connection refused $sentinel"), 'database_refused'],
        [new PDOException("postgres://u:$sentinel@host/db"), 'database_other'],
    ];
    $e42501 = new PDOException($sentinel);
    (new ReflectionProperty(Exception::class, 'code'))->setValue($e42501, '42501');
    $e42883 = new PDOException($sentinel);
    (new ReflectionProperty(Exception::class, 'code'))->setValue($e42883, '42883');
    $cases[] = [$e42501, 'database_permissions'];
    $cases[] = [$e42883, 'database_function'];
    foreach ($cases as [$err, $expectedLabel]) {
        $label = $failMethod->invoke(null, $err);
        if ($label !== $expectedLabel || str_contains($label, $sentinel)) {
            throw new RuntimeException("databaseFailure expected $expectedLabel got $label");
        }
    }
    check(true, 'Supabase::databaseFailure emits only fixed labels with no secret leakage');

    $prevUrl = getenv('DATABASE_URL');
    $prevCert = getenv('PGSSLROOTCERT');
    putenv('DATABASE_URL=postgres://user:pass@127.0.0.1:55489/postgres');
    putenv('PGSSLROOTCERT=/tmp/invalid;sslmode=disable');
    try {
        $badDb = new Database();
        $badDb->one('select 1');
        throw new RuntimeException('Invalid PGSSLROOTCERT accepted');
    } catch (Problem $e) {
        check($e->getCode() === 503, 'invalid PGSSLROOTCERT path rejected with 503');
    } finally {
        putenv($prevUrl === false ? 'DATABASE_URL' : 'DATABASE_URL='.$prevUrl);
        putenv($prevCert === false ? 'PGSSLROOTCERT' : 'PGSSLROOTCERT='.$prevCert);
    }
} finally {
    $allIds = array_merge([$uid, $other], $extraUsers ?? []);
    $placeholders = implode(',', array_fill(0, count($allIds), '?'));
    $root->prepare("delete from auth.users where id in ($placeholders)")->execute($allIds);
}
