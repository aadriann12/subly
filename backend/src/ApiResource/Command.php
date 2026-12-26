<?php

namespace App\ApiResource;

use App\Service\Problem;

final readonly class Command
{
    public const OPS = ['save','delete','payment','settings','method','budget','decision','restore',
        'group','manage','report','device','clear','removeMethod','erase','logout','others'];

    public function __construct(public string $op, public int $revision, public array $payload)
    {
    }

    public static function parse(string $body): self
    {
        if (strlen($body) > 4000000) {
            throw new Problem(413);
        }
        $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !in_array($data['op'] ?? null, self::OPS, true) ||
            !is_int($data['revision'] ?? null) || $data['revision'] < 0 ||
            array_intersect(['uid','owner','admin','role'], array_keys($data))) {
            throw new Problem(400);
        }
        return new self($data['op'], $data['revision'], $data);
    }
}
