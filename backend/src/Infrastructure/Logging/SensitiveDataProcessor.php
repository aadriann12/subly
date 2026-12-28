<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use App\Domain\Validation\SensitiveTextGuard;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

final class SensitiveDataProcessor implements ProcessorInterface
{
    private const REDACTED_KEYS = [
        'authorization',
        'token',
        'secret',
        'password',
        'apikey',
        'api_key',
        'cookie',
        'email',
        'invitation',
        'csv',
        'receipt',
        'pdf',
        'pan',
        'cvv',
        'price',
        'amount',
        'payments',
        'subscriptions',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redactArray($record->context),
            extra: $this->redactArray($record->extra),
        );
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private function redactArray(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (\is_string($key) && $this->isSensitiveKey($key)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            if (\is_array($value)) {
                $clean[$key] = $this->redactArray($value);
            } elseif (\is_string($value)) {
                $clean[$key] = $this->redactString($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::REDACTED_KEYS as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function redactString(string $value): string
    {
        $value = (string) preg_replace('/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [REDACTED]', $value);
        $value = (string) preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[EMAIL]', $value);
        if (SensitiveTextGuard::containsCardLikeSequence($value)) {
            $value = (string) preg_replace('/(?:^|[^0-9])(?:[0-9][ -]?){13,19}(?:$|[^0-9])/', ' [NUM_REDACTED] ', $value);
        }

        return $value;
    }
}
