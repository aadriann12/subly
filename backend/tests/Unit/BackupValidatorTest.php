<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\DomainValidationException;
use App\Domain\Finance\BackupValidator;
use PHPUnit\Framework\TestCase;

final class BackupValidatorTest extends TestCase
{
    /** @return array<string, mixed> */
    private function baseBackup(): array
    {
        return [
            'subscriptions' => [[
                'id' => '11111111-1111-4111-8111-111111111111',
                'name' => 'Hosting',
                'price' => '10',
                'currency' => 'EUR',
                'period' => 'monthly',
                'state' => 'active',
                'start' => '2024-01-01',
                'next' => '2024-01-01',
            ]],
            'payments' => [],
            'subscription_events' => [],
            'payment_methods' => [],
            'budgets' => [],
            'savings_recommendations' => [],
            'settings' => BackupValidator::defaultSettings(),
        ];
    }

    public function testStripsUntrustedFieldsAndDefaultsLegacyVersion(): void
    {
        $raw = array_merge($this->baseBackup(), ['admin' => true, 'uid' => 'evil']);
        $validated = BackupValidator::validate($raw);
        self::assertSame(1, $validated['version']);
        self::assertArrayNotHasKey('admin', $validated);
        self::assertArrayNotHasKey('uid', $validated);
    }

    public function testRejectsFutureVersion(): void
    {
        $this->expectException(DomainValidationException::class);
        BackupValidator::validate(array_merge($this->baseBackup(), ['version' => 2]));
    }

    public function testRejectsDuplicateUuidAcrossCaseAndOrphanPayments(): void
    {
        $dup = $this->baseBackup();
        $dup['subscriptions'][] = array_merge($dup['subscriptions'][0], ['id' => '11111111-1111-4111-8111-111111111111']);
        try {
            BackupValidator::validate($dup);
            self::fail('Expected duplicate ID failure');
        } catch (DomainValidationException) {
            $this->addToAssertionCount(1);
        }

        $orphan = $this->baseBackup();
        $orphan['payments'][] = [
            'id' => '22222222-2222-4222-8222-222222222222',
            'sub' => '99999999-9999-4999-8999-999999999999',
            'kind' => 'paid',
            'due' => '2024-01-01',
            'date' => '2024-01-01',
            'amount' => '10',
            'currency' => 'EUR',
            'rates' => ['EUR' => '1'],
        ];
        $this->expectException(DomainValidationException::class);
        BackupValidator::validate($orphan);
    }

    public function testRestoreImpactReportsBlockedAttachments(): void
    {
        $current = $this->baseBackup();
        $attachments = [['id' => 'aaaa', 'sub' => '11111111-1111-4111-8111-111111111111']];
        $incoming = array_merge($this->baseBackup(), ['subscriptions' => []]);
        self::assertSame(
            ['added' => 0, 'kept' => 0, 'removed' => 1, 'blocked' => 1],
            BackupValidator::restoreImpact($current, $attachments, $incoming),
        );
    }
}
