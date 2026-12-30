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
        if (!self::uuid($uid) || !self::uuid($session) || ($claims['sub'] ?? null) !== $uid ||
            ($claims['iss'] ?? null) !== rtrim(getenv('SUPABASE_URL'), '/').'/auth/v1' ||
            ($claims['aud'] ?? null) !== 'authenticated' || ($claims['role'] ?? null) !== 'authenticated' ||
            ($claims['exp'] ?? 0) <= time() || empty($user['email_confirmed_at']) ||
            ($user['app_metadata']['provider'] ?? null) !== 'google' ||
            ($user['app_metadata']['providers'] ?? []) !== ['google'] ||
            !in_array('oauth', array_column($claims['amr'] ?? [], 'method'), true)) {
            error_log('subly.session.claims_rejected');
            throw new Problem(401);
        }
        try {
            $row = $this->db->one('select * from sc.verify_session(?,?)', [$uid,$session]);
        } catch (\Throwable $error) {
            error_log('subly.session.'.self::databaseFailure($error));
            throw $error;
        }
        if (!$row) {
            error_log('subly.session.session_missing');
            throw new Problem(401);
        }
        if ($row['blocked']) {
            error_log('subly.session.blocked');
            throw new Problem(403);
        }
        if (!$request->isMethodSafe()) {
            $appUrl = rtrim((string) getenv('APP_URL'), '/');
            if (!$appUrl || $request->headers->get('origin') !== $appUrl) {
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

    // Only fixed labels may leave this method. PDO errors can contain credentials.
    private static function databaseFailure(\Throwable $error): string
    {
        if ($error instanceof Problem) {
            return 'database_config_or_role';
        }
        if (!$error instanceof \PDOException) {
            return 'database_runtime';
        }
        $message = strtolower($error->getMessage());
        return match (true) {
            str_contains($message, 'password authentication failed') => 'database_password',
            str_contains($message, 'tenant or user not found') => 'database_pool_user',
            str_contains($message, 'certificate'), str_contains($message, 'ssl error') => 'database_tls',
            str_contains($message, 'translate host name') => 'database_dns',
            str_contains($message, 'timeout'), str_contains($message, 'timed out') => 'database_timeout',
            str_contains($message, 'connection refused') => 'database_refused',
            (string)$error->getCode() === '42501' => 'database_permissions',
            (string)$error->getCode() === '42883' => 'database_function',
            default => 'database_other',
        };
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
        $remaining = true;
        for ($page = 0; $page < 100; ++$page) {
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
            if (!$paths) {
                $remaining = false;
                break;
            }
            $this->remove($paths);
        }
        if ($remaining) {
            throw new Problem(503);
        }
        $this->call('DELETE','/auth/v1/admin/users/'.$user->uid);
    }
}
