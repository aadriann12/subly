<?php

namespace App\Service;

final readonly class Groups
{
    public function __construct(private Database $db, private Rules $rules)
    {
    }

    // Server role, called after revision, membership eligibility and plan checks.
    public function execute(string $uid, array $a): array
    {
        $op = $a['op'] ?? null;
        if (!is_string($op)) {
            throw new Problem(400);
        }
        $g = $a['gid'] ?? null;
        $member = $a['member'] ?? null;
        if ($op === 'create') {
            $name = is_string($a['name'] ?? null) ? trim($a['name']) : '';
            if ($name === '') {
                throw new Problem(400);
            }
            $g = $this->db->one('insert into groups(id,uid,name) values(gen_random_uuid(),?,?) returning id', [$uid,$name])['id'];
        } elseif (in_array($op, ['accept','reject'], true)) {
            $tokenHash = self::tokenHash($a['token'] ?? null);
            $row = $this->db->one('delete from group_invitations where token=? and expires>now() returning gid', [$tokenHash]);
            if (!$row) {
                throw new Problem(409);
            }
            if ($op === 'reject') {
                return [];
            }
            $g = $row['gid'];
        } elseif (!Supabase::uuid($g)) {
            throw new Problem(400);
        }
        // Row lock on groups serializes concurrent invite/accept/remove/share/pay/revoke/delete
        // without requiring UPDATE privilege on shared_subscriptions for subly_runtime.
        $owner = $this->db->one('select uid from groups where id=? for update', [$g])['uid'] ?? null;
        if (!$owner) {
            throw new Problem(403);
        }
        if ($op === 'create' || $op === 'accept') {
            $this->db->rows('insert into group_members(gid,uid,name) select ?,id,name from profiles where id=? on conflict do nothing', [$g,$uid]);
            return [];
        }
        $members = array_column($this->db->rows('select uid from group_members where gid=?', [$g]), 'uid');
        if (!in_array($uid, $members, true) || ($uid !== $owner && !($op === 'remove' && $uid === $member))) {
            throw new Problem(403);
        }
        if (in_array($op, ['pay','notify','remove'], true) && !in_array($member, $members, true)) {
            throw new Problem(403);
        }
        switch ($op) {
            case 'invite':
                $token = bin2hex(random_bytes(32));
                $this->db->rows('insert into group_invitations(token,gid) values(?,?)', [hash('sha256', $token),$g]);
                return compact('token');
            case 'revoke':
                if (array_key_exists('token', $a) && $a['token'] !== null) {
                    $tokenHash = self::tokenHash($a['token']);
                    $deleted = $this->db->one('delete from group_invitations where gid=? and token=? returning gid', [$g,$tokenHash]);
                    if (!$deleted) {
                        throw new Problem(409);
                    }
                } else {
                    $this->db->rows('delete from group_invitations where gid=?', [$g]);
                }
                break;
            case 'remove':
                if ($member === $owner) {
                    throw new Problem(409);
                }
                $this->db->rows('delete from group_members where gid=? and uid=?', [$g,$member]);
                break;
            case 'delete':
                $this->db->rows('delete from groups where id=?', [$g]);
                break;
            case 'share':
                $name = is_string($a['name'] ?? null) ? trim($a['name']) : '';
                $currency = $a['currency'] ?? null;
                $amount = self::positiveInt($a['amount'] ?? null);
                if ($name === '' || !is_string($currency) || !in_array($currency, ['EUR','USD','GBP'], true)) {
                    throw new Problem(400);
                }
                $shares = $a['shares'] ?? $this->rules->run('split', ['members' => $members,'amount' => $amount]);
                if (!is_array($shares) || !$shares) {
                    throw new Problem(409);
                }
                $total = 0;
                foreach ($shares as $k => $v) {
                    if (!is_string($k) || !in_array($k, $members, true) || !is_int($v) || $v < 0 || $v > $amount || $total > $amount - $v) {
                        throw new Problem(409);
                    }
                    $total += $v;
                }
                if ($total !== $amount) {
                    throw new Problem(409);
                }
                $shareId = self::optionalUuid($a['id'] ?? null);
                $subId = self::optionalUuid($a['sub'] ?? null);
                if ($subId !== null) {
                    $owned = $this->asUser($uid, fn (): bool => (bool)$this->db->one('select 1 from subscriptions where uid=? and id=?', [$uid,$subId]));
                    if (!$owned) {
                        throw new Problem(403);
                    }
                }
                try {
                    if ($shareId !== null) {
                        $row = $this->db->one(
                            'insert into shared_subscriptions(id,gid,name,amount,currency,shares) values(?,?,?,?,?,?) returning id',
                            [$shareId,$g,$name,$amount,$currency,json_encode($shares, JSON_THROW_ON_ERROR)]
                        );
                    } else {
                        $row = $this->db->one(
                            'insert into shared_subscriptions(id,gid,name,amount,currency,shares) values(gen_random_uuid(),?,?,?,?,?) returning id',
                            [$g,$name,$amount,$currency,json_encode($shares, JSON_THROW_ON_ERROR)]
                        );
                    }
                } catch (\PDOException $e) {
                    if ((string)$e->getCode() === '23505') {
                        throw new Problem(409);
                    }
                    throw $e;
                }
                if ($subId !== null) {
                    $insertedShareId = $row['id'];
                    $this->asUser($uid, function () use ($uid, $insertedShareId, $g, $subId): void {
                        try {
                            $this->db->rows(
                                'insert into sc.shared_subscription_links(uid,share,gid,sub) values(?,?,?,?)',
                                [$uid,$insertedShareId,$g,$subId]
                            );
                        } catch (\PDOException $e) {
                            if ((string)$e->getCode() === '23505') {
                                throw new Problem(409);
                            }
                            throw $e;
                        }
                    });
                }
                break;
            case 'pay':
                $share = $a['share'] ?? null;
                if (!Supabase::uuid($share)) {
                    throw new Problem(400);
                }
                $amount = self::positiveInt($a['amount'] ?? null);
                $payId = self::optionalUuid($a['id'] ?? null);
                // Serialized by the FOR UPDATE lock on groups above.
                $shared = $this->db->one('select shares from shared_subscriptions where gid=? and id=?', [$g,$share]);
                if (!$shared) {
                    throw new Problem(403);
                }
                $shares = json_decode($shared['shares'], true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($shares) || !array_key_exists($member, $shares) || !is_int($shares[$member]) || $shares[$member] <= 0) {
                    throw new Problem(409);
                }
                $paid = $this->db->one(
                    'select coalesce(sum(amount), 0)::bigint as total from contributions where gid=? and share=? and uid=?',
                    [$g,$share,$member]
                );
                if ($amount > $shares[$member] - (int)$paid['total']) {
                    throw new Problem(409);
                }
                try {
                    if ($payId !== null) {
                        $this->db->rows(
                            'insert into contributions(id,gid,share,uid,amount) values(?,?,?,?,?)',
                            [$payId,$g,$share,$member,$amount]
                        );
                    } else {
                        $this->db->rows(
                            'insert into contributions(id,gid,share,uid,amount) values(gen_random_uuid(),?,?,?,?)',
                            [$g,$share,$member,$amount]
                        );
                    }
                } catch (\PDOException $e) {
                    if ((string)$e->getCode() === '23505') {
                        throw new Problem(409);
                    }
                    throw $e;
                }
                break;
            case 'notify':
                $this->db->rows(
                    "insert into notifications(uid,id,data) values(?,gen_random_uuid(),jsonb_build_object('body','Revisa tus aportaciones / Check your contributions','date',current_date))",
                    [$member]
                );
                break;
            default:
                throw new Problem(400);
        }
        return [];
    }

    private function asUser(string $uid, callable $fn): mixed
    {
        $failed = false;
        try {
            $this->db->scope($uid);
            return $fn();
        } catch (\Throwable $e) {
            $failed = true;
            throw $e;
        } finally {
            if (!$failed) {
                $this->db->rows('reset role');
            } else {
                try {
                    $this->db->rows('reset role');
                } catch (\Throwable) {
                }
            }
        }
    }

    private static function tokenHash(mixed $token): string
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new Problem(400);
        }
        return hash('sha256', $token);
    }

    private static function positiveInt(mixed $value): int
    {
        if (!is_int($value) || $value <= 0 || $value > 99999999999) {
            throw new Problem(400);
        }
        return $value;
    }

    private static function optionalUuid(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!Supabase::uuid($value)) {
            throw new Problem(400);
        }
        return $value;
    }
}
