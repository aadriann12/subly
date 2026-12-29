<?php

use App\Kernel;
use App\Service\{Database,Problem,Receipts};
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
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
$mock = new MockHttpClient(function ($method, $url, $opts) use (&$requestTokens, &$objects) {
    if (str_contains($url, '/storage/v1/object/')) {
        $key = basename($url);
        if ($method === 'POST') {
            $objects[$key] = $opts['body'];
        }
        return new MockResponse($method === 'GET' ? $objects[$key] : '{}');
    }
    if (str_contains($url, '/logout?')) {
        return new MockResponse('', ['http_code' => 204]);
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
    writeOp($a,11,'logout');
    $root->prepare('delete from auth.sessions where id=?')->execute([$sid]);
    requestApi('GET','/session',401,$a);
    check(true,'revoked session denied after simulated logout');
} finally {
    $root->prepare('delete from auth.users where id in (?,?)')->execute([$uid,$other]);
}
