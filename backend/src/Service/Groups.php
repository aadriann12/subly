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
        $op = $a['op'];
        $g = $a['gid'] ?? null;
        $member = $a['member'] ?? null;
        if ($op === 'create') {
            $g = $this->db->one('insert into groups values(gen_random_uuid(),?,?) returning id', [$uid,$a['name'] ?? null])['id'];
        } elseif (in_array($op, ['accept','reject'], true)) {
            $row = $this->db->one('delete from group_invitations where token=? and expires>now() returning gid', [hash('sha256', $a['token'] ?? '')]);
            if (!$row) {
                throw new Problem(409);
            }
            if ($op === 'reject') {
                return [];
            }
            $g = $row['gid'];
        }
        $owner = $this->db->one('select uid from groups where id=? for update', [$g])['uid'] ?? null;
        if (!$owner) {
            throw new Problem(403);
        }
        if ($op === 'create' || $op === 'accept') {
            $this->db->rows('insert into group_members select ?,id,name from profiles where id=? on conflict do nothing', [$g,$uid]);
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
            case 'remove':
                if ($member === $owner) {
                    throw new Problem(409);
                }
                $this->db->rows('delete from group_members where gid=? and uid=?', [$g,$member]);
                break;
            case 'delete': $this->db->rows('delete from groups where id=?', [$g]);
                break;
            case 'share':
                if (!isset($a['amount'],$a['name'],$a['currency'])) {
                    throw new Problem(400);
                }
                $shares = $a['shares'] ?? $this->rules->run('split', ['members' => $members,'amount' => $a['amount']]);
                if (array_diff(array_keys($shares), $members) || array_sum($shares) !== $a['amount']) {
                    throw new Problem(409);
                }
                $this->db->rows('insert into shared_subscriptions values(gen_random_uuid(),?,?,?,?,?)', [$g,$a['name'],$a['amount'],$a['currency'],json_encode($shares)]);
                break;
            case 'pay':
                $this->db->rows('insert into contributions(id,gid,share,uid,amount) values(gen_random_uuid(),?,?,?,?)', [$g,$a['share'] ?? null,$member,$a['amount'] ?? null]);
                break;
            case 'notify':
                $this->db->rows("insert into notifications values(?,gen_random_uuid(),jsonb_build_object('body','Revisa tus aportaciones / Check your contributions','date',current_date))", [$member]);
                break;
            default: throw new Problem(400);
        }
        return [];
    }
}
