<?php

namespace App\Service;

use App\ApiResource\Command;

final readonly class Ledger
{
    private const TABLES = ['subscriptions','payments','subscription_events','payment_methods','budgets','savings_recommendations'];

    public function __construct(private Database $db, private Rules $rules, private Groups $groups)
    {
    }

    /** Caller has already set the local authenticated role. */
    public function book(string $uid): array
    {
        $raw = $this->db->one('select data from user_settings where uid=?', [$uid]);
        $book = ['settings' => $raw ? json_decode($raw['data'], true, 64, JSON_THROW_ON_ERROR) : $this->rules->run('initial')];
        foreach (self::TABLES as $table) {
            $book[$table] = array_map(
                fn ($r) => json_decode($r['data'], true, 64, JSON_THROW_ON_ERROR),
                $this->db->rows("select data from $table where uid=?", [$uid])
            );
        }
        return $book;
    }

    private function collection(string $table, bool $limited = false): array
    {
        $order = match (true) {
            in_array($table, ['providers', 'defaults'], true) => ' order by name collate "C"',
            $limited => ' order by 1 desc limit 500',
            default => '',
        };
        $rows = $this->db->rows("select * from $table$order");
        foreach ($rows as &$row) {
            foreach (['data','limits','shares'] as $k) {
                if (isset($row[$k])) {
                    $row[$k] = json_decode($row[$k], false, 64, JSON_THROW_ON_ERROR);
                }
            }
            if (isset($row['amount'])) {
                $row['amount'] = (string)$row['amount'];
            }
        }
        return $rows;
    }

    public function read(Account $account, bool $management): array
    {
        return $this->db->transaction(function () use ($account, $management) {
            $uid = $account->uid;
            $out = $this->db->one('select revision,plan from profiles where id=?', [$uid]);
            $this->db->scope($uid);
            $admin = $account->admin && $this->db->one('select admin() ok')['ok'];
            if ($management && !$admin) {
                throw new Problem(403);
            }
            foreach (['groups','group_members','shared_subscriptions','contributions','providers','defaults',
                'feature_flags','notifications','attachments','plans'] as $t) {
                $out[$t] = $this->collection($t);
            }
            if ($management) {
                foreach (['profiles','jobs','reports','audit_logs'] as $t) {
                    $out[$t] = $this->collection($t, true);
                }
                $out['stats'] = $this->db->one("select count(*)::text users,(count(*) filter(where seen>now()-interval '30 days'))::text active, service_count()::text services from profiles");
                $out['signups'] = $this->db->rows("select to_char(created,'YYYY-MM') as month,count(*)::text n from profiles group by 1 order by 1");
                try {
                    $this->db->rows('reset role');
                    $out['stats'] += $this->db->one('select count(*)::text errors from notification_deliveries where attempts>0 and sent is null');
                } finally {
                    $this->db->scope($uid);
                }
            }
            return $this->book($uid) + $out + compact('uid', 'admin');
        }, true);
    }

    private function put(string $uid, string $table, array $item): void
    {
        $data = json_encode($item, JSON_THROW_ON_ERROR);
        if ($table === 'settings') {
            $this->db->rows('insert into user_settings values(?,?) on conflict(uid) do update set data=excluded.data', [$uid,$data]);
        } elseif (in_array($table, ['payments','subscription_events'], true)) {
            $this->db->rows("insert into $table(uid,id,sub,data) values(?,?,?,?)", [$uid,$item['id'],$item['sub'],$data]);
        } elseif (in_array($table, self::TABLES, true)) {
            $this->db->rows("insert into $table values(?,?,?) on conflict(uid,id) do update set data=excluded.data", [$uid,$item['id'],$data]);
        } else {
            throw new Problem(400);
        }
    }

    private function restore(string $uid, array $book): void
    {
        $params = [$uid,'{'.implode(',', array_column($book['subscriptions'], 'id')).'}'];
        // Lock omitted parents before checking attachments in a fresh READ COMMITTED statement.
        $this->db->rows('select id from subscriptions where uid=? and id<>all(?::uuid[]) for update', $params);
        if ($this->db->one('select 1 from attachments where uid=? and sub<>all(?::uuid[]) limit 1', $params)) {
            throw new Problem(409);
        }
        foreach (array_slice(self::TABLES, 1) as $t) {
            $this->db->rows("delete from $t where uid=?", [$uid]);
        }
        $this->db->rows('delete from subscriptions where uid=? and id<>all(?::uuid[])', $params);
        foreach (self::TABLES as $t) {
            foreach ($book[$t] as $item) {
                $this->put($uid, $t, $item);
            }
        }
        $this->put($uid, 'settings', $book['settings']);
    }

    public function execute(Account $account, Command $command): array
    {
        return $this->db->transaction(function () use ($account, $command) {
            $uid = $account->uid;
            $op = $command->op;
            $a = $command->payload;
            $profile = $this->db->one('update profiles set revision=revision+1 where id=? and revision=? and not suspended returning plan', [$uid,$command->revision]);
            if (!$profile) {
                throw new Problem(409);
            }
            $this->db->scope($uid);
            if ($op === 'manage' && (!$account->admin || !$this->db->one('select admin() ok')['ok'])) {
                throw new Problem(403);
            }
            $feature = match ($op) {
                'save' => !empty($a['imported']) ? 'files' : 'subs','restore' => 'files','group' => 'groups','decision' => 'saving',default => ''
            };
            $access = $profile + ['plans' => $this->collection('plans'),'feature_flags' => $this->collection('feature_flags')];
            $book = in_array($op, ['save','settings','payment'], true) ? $this->book($uid) : ['settings' => null];
            $v = $this->rules->run('validate', compact('access', 'feature', 'book') + ['command' => $a]);
            $this->db->rows('reset role');
            $this->db->rows('insert into audit_logs(actor,action) values(?,?)', [$uid,$op === 'manage' ? 'manage.'.$v['action'] : $op]);
            if ($op === 'group') {
                return $this->groups->execute($uid, $v);
            }
            if ($op === 'report') {
                $this->db->rows('insert into reports(uid,body) values(?,?)', [$uid,$v['body']]);
                return [];
            }
            $this->db->scope($uid);
            switch ($op) {
                case 'save':
                    foreach ($v['items'] as $s) {
                        $this->put($uid, 'subscriptions', $s);
                    }
                    foreach ($v['events'] as $e) {
                        $this->put($uid, 'subscription_events', $e);
                    }
                    if (!empty($a['imported'])) {
                        $this->db->rows(
                            'insert into imports values(?,gen_random_uuid(),?)',
                            [$uid,json_encode(['n' => count($v['items']),'date' => $v['date']])]
                        );
                    }
                    break;
                case 'delete':
                    $this->db->rows('delete from subscriptions where uid=? and id=any(?::uuid[])', [$uid,'{'.implode(',', $v['ids']).'}']);
                    break;
                case 'payment': $this->put($uid, 'payments', $v);
                    break;
                case 'method': $this->put($uid, 'payment_methods', $v);
                    break;
                case 'removeMethod': $this->db->rows('delete from payment_methods where uid=? and id=?', [$uid,$v['id']]);
                    break;
                case 'budget': $this->put($uid, 'budgets', $v);
                    break;
                case 'decision': $this->put($uid, 'savings_recommendations', $v);
                    break;
                case 'settings':
                    if ($v['budget']) {
                        $this->put($uid, 'budgets', $v['budget']);
                    }
                    foreach ($v['items'] as $s) {
                        $this->put($uid, 'subscriptions', $s);
                    }
                    $this->put($uid, 'settings', $v['value']);
                    break;
                case 'restore': $this->restore($uid, $v);
                    break;
                case 'clear': $this->db->rows('delete from notifications where uid=?', [$uid]);
                    break;
                case 'device':
                    $this->db->rows("delete from push_devices where uid=? and data->>'endpoint'=?", [$uid,$v['endpoint']]);
                    $this->db->rows('insert into push_devices values(?,gen_random_uuid(),?)', [$uid,json_encode($v)]);
                    break;
                case 'manage': $this->manage($v);
                    break;
                default: throw new Problem(400);
            }
            return [];
        });
    }

    private function manage(array $v): void
    {
        $result = match ($v['action']) {
            'suspend' => $this->db->one('update profiles set suspended=? where id=? returning id', [$v['value'],$v['id']]),
            'resolve' => $this->db->one('update reports set resolved=true where id=? returning id', [$v['id']]),
            'category' => $this->db->one('insert into defaults(name) values(?) returning name', [$v['name']]),
            'provider' => $this->db->one('insert into providers(name,domain,category) values(?,?,?) on conflict(name) do update set domain=excluded.domain,category=excluded.category returning name', [$v['name'],$v['domain'],$v['category']]),
            'flag' => $this->db->one('insert into feature_flags values(?,?) on conflict(name) do update set enabled=excluded.enabled returning name',[$v['name'],$v['value']]),
        };
        if (!$result) {
            throw new Problem(403);
        }
    }
}
