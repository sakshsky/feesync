<?php

namespace App\Platform;

use InvalidArgumentException;

/**
 * Persist money as DECIMAL, calculate in paise. Percentages use basis points.
 * Do not multiply floating-point amounts or round individual receipts.
 */
final class FinanceTerms
{
    public static function paise(int|float|string $value): int
    {
        if (!preg_match('/\A(\d{1,16})(?:\.(\d{1,2}))?\z/', (string) $value, $parts)) {
            throw new InvalidArgumentException('Use a non-negative amount with up to two decimal places.');
        }
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    public static function decimal(int $paise): string
    {
        return ($paise < 0 ? '-' : '').intdiv(abs($paise), 100).'.'.sprintf('%02d', abs($paise) % 100);
    }

    public static function calculate(string $model, array $terms, int $units, int $recovered, bool $first): array
    {
        if ($units < 0 || $recovered < 0) {
            throw new InvalidArgumentException('Invalid invoice basis.');
        }
        $rate = self::paise($terms['per_unit'] ?? 0);
        $retainer = self::paise($terms['retainer'] ?? 0) * (int) ($terms['retainer_count'] ?? 1);
        $bps = self::paise($terms['success_pct'] ?? 0);
        if ($bps > 10000) {
            throw new InvalidArgumentException('A percentage must be between 0 and 100.');
        }
        $success = intdiv($recovered, 10000) * $bps + intdiv(($recovered % 10000) * $bps + 5000, 10000);
        $lines = match ($model) {
            'PER_STUDENT' => ['units' => $units * $rate],
            'RETAINER' => ['retainer' => $retainer],
            'SUCCESS_FEE' => ['success' => $success],
            'HYBRID' => ['retainer' => $retainer, 'success' => $success],
            default => throw new InvalidArgumentException('Unknown billing model.'),
        };
        if ($first && ($setup = self::paise($terms['setup_fee'] ?? 0))) {
            $lines['setup'] = $setup;
        }
        $amount = array_sum($lines);
        if (!is_int($amount) || $amount > 999999999999999999) {
            throw new InvalidArgumentException('Invoice amount is outside the supported range.');
        }

        return ['lines' => array_map(self::decimal(...), $lines), 'fee_amount' => self::decimal($amount)];
    }
}
