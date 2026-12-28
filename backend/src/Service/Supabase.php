<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\HttpFoundation\Request;

final readonly class Supabase
{
    public function __construct(private HttpClientInterface $http, private Database $db)
    {
    }

    public function call(string $method, string $path, array $options = [], ?string $bearer = null): string
    {
        $base = getenv('SUPABASE_URL');
        $key = getenv($bearer === null ? 'SUPABASE_SERVICE_ROLE_KEY' : 'SUPABASE_PUBLISHABLE_KEY');
        if (!$key || !str_starts_with((string)$base, 'https://')) {
            throw new Problem(503);
        }
        $options['headers']['apikey'] = $key;
        $options['auth_bearer'] = $bearer ?? $key;
        try {
            $r = $this->http->request(
                $method,
                rtrim($base, '/').$path,
                $options + ['max_redirects' => 0,'max_duration' => 10]
            );
            $status = $r->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return $r->getContent(false);
            }
        } catch (\Throwable) {
            throw new Problem(503);
        }
        throw new Problem($bearer !== null && in_array($status, [401,403]) ? 401 : 503);
    }

    public function verify(Request $request): Account
    {
        $auth = $request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer ([\w-]+\.([\w-]+)\.[\w-]+)$/D', $auth, $m)) {
            throw new Problem(401);
        }
        $token = $m[1];
        // Verify this exact token with GoTrue before trusting ANY claims.
        $user = json_decode($this->call('GET', '/auth/v1/user', [], $token), true);
        $claims = json_decode(base64_decode(strtr($m[2], '-_', '+/'), true) ?: '', true);
        $uid = $user['id'] ?? '';
        $session = $claims['session_id'] ?? '';
        $methods = is_array($claims['amr'] ?? null) ? array_column($claims['amr'], 'method') : [];
        $providers = $user['app_metadata']['providers'] ?? [];
        // Linked email accounts may retain email as their primary provider.
        $google = in_array('oauth', $methods, true) && is_array($providers)
            && in_array('google', $providers, true) && !array_diff($providers, ['email','google'])
            && in_array('google', array_column($user['identities'] ?? [], 'provider'), true);
        if (!self::uuid($uid) || !self::uuid($session) || ($claims['sub'] ?? null) !== $uid ||
            ($claims['iss'] ?? null) !== rtrim(getenv('SUPABASE_URL'), '/').'/auth/v1' ||
            ($claims['aud'] ?? null) !== 'authenticated' || ($claims['role'] ?? null) !== 'authenticated' ||
            ($claims['exp'] ?? 0) <= time() || empty($user['email_confirmed_at']) ||
            !empty($user['is_anonymous']) ||
            (!$google && !in_array('password', $methods, true))) {
            throw new Problem(401);
        }
        $row = $this->db->one('select * from sc.verify_session(?,?)', [$uid,$session]);
        if (!$row) {
            throw new Problem(401);
        }
        if ($row['blocked']) {
            throw new Problem(403);
        }
        if (!$request->isMethodSafe()) {
            if ($request->headers->get('origin') !== getenv('APP_URL') || !getenv('APP_URL')) {
                throw new Problem(403);
            }
            $n = $this->db->one("insert into sc.throttle values(?,date_trunc('minute',now()),1)
                on conflict(uid,minute) do update set n=sc.throttle.n+1 returning n", [$uid]);
            if ($n['n'] > 60) {
                throw new Problem(429);
            }
        }
        return new Account($uid, $row['is_admin'], $token);
    }

    public static function uuid(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $id);
    }

    public function remove(array $paths): void
    {
        $this->call('DELETE', '/storage/v1/object/receipts', ['json' => ['prefixes' => $paths]]);
    }

    public function erase(Account $user): void
    {
        $this->db->one("insert into sc.audit_logs(actor,action) values(?,'erase')", [$user->uid]);
        do {
            $list = json_decode($this->call(
                'POST',
                '/storage/v1/object/list/receipts',
                ['json' => ['prefix' => $user->uid.'/','limit' => 100]]
            ), true, 64, JSON_THROW_ON_ERROR);
            $paths = [];
            foreach ($list as $file) {
                if (!self::uuid($file['name'] ?? null)) {
                    throw new Problem(409);
                }
                $paths[] = $user->uid.'/'.$file['name'];
            }
            if ($paths) {
                $this->remove($paths);
            }
        } while ($paths);
        $this->call('DELETE','/auth/v1/admin/users/'.$user->uid);
    }
}
