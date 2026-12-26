<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\{Request,Response,JsonResponse};

final readonly class Receipts
{
    private const MAX = 2097152;
    public function __construct(private Database $db, private Supabase $storage)
    {
    }

    public static function sanitize(string $bytes, bool $logo): array
    {
        if (strlen($bytes) > self::MAX) {
            throw new Problem(413);
        }
        if (!$logo && str_starts_with($bytes, '%PDF-') && str_contains(substr($bytes, -1024), '%%EOF')) {
            return [$bytes,'application/pdf'];
        }
        $s = @getimagesizefromstring($bytes);
        if (!$s || !in_array($s[2], [IMAGETYPE_JPEG,IMAGETYPE_PNG], true) || $s[0] * $s[1] > 16000000) {
            throw new Problem(409);
        }
        $source = @imagecreatefromstring($bytes);
        if (!$source) {
            throw new Problem(409);
        }
        $ratio = min(1, ($logo ? 192 : 1800) / max($s[0], $s[1]));
        $width = max(1, (int)round($s[0] * $ratio));
        $height = max(1, (int)round($s[1] * $ratio));
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $s[0], $s[1]);
        ob_start();
        try {
            imagepng($image);
            $png = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$png || strlen($png) > self::MAX) {
            throw new Problem(413);
        }
        return [$png,'image/png'];
    }

    public function handle(Request $req, Account $user): Response
    {
        $id = $req->query->get('id');
        if (!Supabase::uuid($id)) {
            throw new Problem(400);
        }
        $uid = $user->uid;
        $path = $uid.'/'.$id;
        $uploaded = false;
        try {
            return $this->db->transaction(function () use ($req, $id, $uid, $path, &$uploaded) {
                $this->db->scope($uid);
                if ($req->isMethod('POST')) {
                    $sub = $req->query->get('sub');
                    if (!Supabase::uuid($sub)) {
                        throw new Problem(400);
                    }
                    if (!$this->db->one('select 1 from subscriptions where uid=? and id=? for key share', [$uid,$sub])) {
                        throw new Problem(403);
                    }
                    $logo = $req->query->has('logo');
                    [$bytes,$contentType] = self::sanitize($req->getContent(), $logo);
                    $this->db->rows(
                        'insert into attachments(uid,id,sub,data) values(?,?,?,?)',
                        [$uid,$id,$sub,json_encode(compact('logo', 'contentType'))]
                    );
                    $this->db->rows('reset role');
                    if ($this->db->one('select 1 from storage_cleanup where path=?', [$path])) {
                        throw new Problem(409);
                    }
                    $this->storage->call(
                        'POST',
                        '/storage/v1/object/receipts/'.$path,
                        ['headers' => ['Content-Type' => $contentType,'x-upsert' => 'false'],'body' => $bytes]
                    );
                    $uploaded = true;
                    return new JsonResponse((object)[]);
                }
                $row = $this->db->one('select data from attachments where uid=? and id=?', [$uid,$id]);
                if (!$row) {
                    throw new Problem(403);
                }
                if ($req->isMethod('DELETE')) {
                    // Trigger 004 queues deletion even if the storage service is unavailable.
                    $this->db->rows('delete from attachments where uid=? and id=?', [$uid,$id]);
                    return new JsonResponse((object)[]);
                }
                $data = json_decode($row['data'], true, 16, JSON_THROW_ON_ERROR);
                $png = $data['contentType'] === 'image/png';
                $bytes = $this->storage->call('GET', '/storage/v1/object/authenticated/receipts/'.$path);
                return new Response($bytes, 200, [
                    'Content-Type' => $png ? 'image/png' : 'application/pdf',
                    'Content-Disposition' => $png && $data['logo'] ? 'inline' : 'attachment; filename="receipt.'.($png ? 'png' : 'pdf').'"',
                    'Content-Security-Policy' => "default-src 'none'; sandbox",
                ]);
            });
        } catch (\Throwable $e) {
            if ($uploaded) {
                $this->storage->remove([$path]);
            }
            throw $e;
        }
    }
}
