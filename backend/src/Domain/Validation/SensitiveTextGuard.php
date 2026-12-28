<?php

declare(strict_types=1);

namespace App\Domain\Validation;

final class SensitiveTextGuard
{
    private const CARD_LIKE_REGEX = '/(?:^|[^0-9])(?:[0-9][ -]?){13,19}(?:$|[^0-9])/';
    private const COMBINED_METHOD_REGEX = '/[0-9](?:[ -]*[0-9]){11}/';

    public static function containsNullByte(string $value): bool
    {
        return str_contains($value, "\0");
    }

    public static function containsCardLikeSequence(string $value): bool
    {
        return preg_match(self::CARD_LIKE_REGEX, $value) === 1;
    }

    public static function containsCombinedMethodDigits(
        string $name,
        string $bank,
        string $type,
        string $expiry,
    ): bool {
        $joined = implode(' ', [$name, $bank, $type, $expiry]);

        return preg_match(self::COMBINED_METHOD_REGEX, $joined) === 1;
    }
}
