<?php

declare(strict_types=1);

namespace App\Domain\Access;

final class AccessPolicy
{
    /**
     * Evalúa si una funcionalidad está permitida según el plan y las banderas.
     * En esta etapa Free, Premium y Family no tienen límites comerciales activos.
     *
     * @param list<array{id: string, limits: array<string, int>}> $plans
     * @param list<array{name: string, enabled: bool}> $featureFlags
     */
    public static function allowed(
        string $plan,
        array $plans,
        array $featureFlags,
        string $feature,
        int $count = 0,
    ): bool {
        foreach ($featureFlags as $flag) {
            if ($flag['name'] === $feature && !$flag['enabled']) {
                return false;
            }
        }

        foreach ($plans as $planRow) {
            if ($planRow['id'] === $plan) {
                $limit = $planRow['limits'][$feature] ?? null;

                return $limit === null || $count < $limit;
            }
        }

        return true;
    }
}
