<?php

namespace App\Service;

use Minishlink\WebPush\{Subscription,WebPush};
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class Reminders
{
    public function __construct(
        private Database $db,
        private Ledger $ledger,
        private Rates $rates,
        private Rules $rules,
        private Supabase $storage,
        private HttpClientInterface $http
    ) {
    }

    public function run(): array
    {
        $job = $this->db->one('insert into sc.jobs default values returning id')['id'];
        $errors = 0;
        try {
            $paths = array_column($this->db->rows('select path from sc.storage_cleanup order by queued limit 100'), 'path');
            if ($paths) {
                $this->storage->remove($paths);
                foreach ($paths as $path) {
                    $this->db->rows('delete from sc.storage_cleanup where path=?', [$path]);
                }
            }
        } catch (\Throwable) {
            ++$errors;
        }
        $this->db->rows("delete from sc.throttle where minute<now()-interval '1 day'");
        $this->db->rows("delete from sc.group_invitations where expires<now()");
        $rates = $this->rates->get()['rates'];
        foreach ($this->db->rows('select id from sc.profiles where not suspended') as $row) {
            try {
                $this->db->transaction(fn () => $this->schedule($row['id'], $rates));
            } catch (\Throwable) {
                ++$errors;
            }
        }
        $pending = $this->db->rows("update sc.notification_deliveries set attempts=attempts+1,
            retry=now()+interval '10 minutes'*(attempts+1) where (uid,key,channel) in
            (select uid,key,channel from sc.notification_deliveries where sent is null and attempts<5
             and retry<=now() order by retry limit 100 for update skip locked) returning *");
        foreach ($pending as $item) {
            try {
                $this->deliver($item);
                $this->db->rows(
                    'update sc.notification_deliveries set sent=now() where uid=? and key=? and channel=?',
                    [$item['uid'],$item['key'],$item['channel']]
                );
            } catch (\Throwable) {
                ++$errors;
            }
        }
        $this->db->rows('update sc.jobs set finished=now(),errors=? where id=?', [$errors,$job]);
        return compact('errors');
    }

    private function schedule(string $uid, array $rates): void
    {
        $this->db->scope($uid);
        $book = $this->ledger->book($uid);
        $p = $book['settings'];
        $batch = $this->rules->run('notices', compact('book', 'rates'));
        $channels = ['app'];
        if ($p['email']) {
            $channels[] = 'email';
        }
        if ($p['push']) {
            foreach ($this->db->rows('select id from push_devices where uid=?', [$uid]) as $d) {
                $channels[] = 'push'.$d['id'];
            }
        }
        $this->db->rows('reset role');
        foreach ($batch['items'] as $alert) {
            foreach ($channels as $channel) {
                $inserted = $this->db->one(
                    'insert into notification_deliveries(uid,key,channel,body,sent)
                  values(?,?,?,?,case when ? then now() else null end) on conflict do nothing returning key',
                    [$uid,$alert['key'],$channel,$alert['body'],$channel === 'app']
                );
                if ($inserted && $channel === 'app') {
                    $this->db->rows(
                        'insert into notifications values(?,gen_random_uuid(),?)',
                        [$uid,json_encode(['body' => $alert['body'],'date' => $batch['day']], JSON_THROW_ON_ERROR)]
                    );
                }
            }
        }
    }

    private function deliver(array $item): void
    {
        ['uid' => $uid,'key' => $key,'channel' => $channel,'body' => $body] = $item;
        $recipient = $this->db->transaction(function () use ($uid, $channel) {
            $account = $this->db->one('select email from profiles where id=? and not suspended', [$uid]);
            if (!$account) {
                return null;
            }
            $this->db->scope($uid);
            $row = $this->db->one('select data from user_settings where uid=?', [$uid]);
            if (!$row) {
                return null;
            }
            $settings = json_decode($row['data'], true, 64, JSON_THROW_ON_ERROR);
            if ($channel === 'email' && $settings['email']) {
                return $account['email'];
            }
            if (str_starts_with($channel, 'push') && $settings['push']) {
                $device = $this->db->one('select data from push_devices where uid=? and id=?', [$uid,substr($channel, 4)]);
                if ($device) {
                    return json_decode($device['data'], true, 16, JSON_THROW_ON_ERROR);
                }
            }
            return null;
        });
        if (!$recipient) {
            return;
        }
        if ($channel === 'email') {
            if (!getenv('RESEND_API_KEY') || !getenv('MAIL_FROM')) {
                throw new Problem(503);
            }
            $this->http->request('POST', 'https://api.resend.com/emails', [
                'auth_bearer' => getenv('RESEND_API_KEY'),'max_duration' => 8,'max_redirects' => 0,
                'headers' => ['Idempotency-Key' => hash('sha256', $uid.$key)],
                'json' => ['from' => getenv('MAIL_FROM'),'to' => $recipient,'subject' => 'Subly','text' => $body],
            ])->getContent();
        } else {
            if (!preg_match('~^https://(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com)/[\w:/=-]+$~D', $recipient['endpoint'])) {
                throw new Problem(400);
            }
            $push = new WebPush(['VAPID' => ['subject' => getenv('VAPID_CONTACT'),'publicKey' => getenv('NEXT_PUBLIC_VAPID_KEY'),
                'privateKey' => getenv('VAPID_PRIVATE_KEY')]], [], 8, ['allow_redirects' => false]);
            $report = $push->sendOneNotification(Subscription::create($recipient), json_encode(['tag' => $key]));
            if (!$report->isSuccess()) {
                throw new Problem(503);
            }
        }
    }
}
