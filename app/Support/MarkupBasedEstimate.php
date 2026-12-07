<?php

namespace App\Support;

/**
 * Cent-rounded estimates using the confirmed 30% markup on supplier cost.
 * These are estimates from recorded selling revenue, not verified costs.
 */
final class MarkupBasedEstimate
{
    /**
     * Return estimated COGS and gross profit for a nonnegative revenue amount.
     * Invalid and negative values are deliberately unavailable.
     */
    public static function fromRevenue(mixed $revenue): ?array
    {
        if (is_float($revenue)) {
            if (!is_finite($revenue) || $revenue < 0) {
                return null;
            }
            $revenue = number_format($revenue, 2, '.', '');
        } elseif (is_int($revenue)) {
            if ($revenue < 0) {
                return null;
            }
            $revenue = (string) $revenue;
        }

        if (!is_string($revenue) || !preg_match('/^(\d+)(?:\.(\d{1,2}))?$/D', $revenue, $parts)) {
            return null;
        }

        $whole = ltrim($parts[1], '0') ?: '0';
        $maxWhole = (string) intdiv(PHP_INT_MAX, 100);
        if (strlen($whole) > strlen($maxWhole)
            || (strlen($whole) === strlen($maxWhole) && strcmp($whole, $maxWhole) > 0)) {
            return null;
        }

        $fraction = (int) str_pad($parts[2] ?? '', 2, '0');
        $wholeCents = (int) $whole * 100;
        if ($wholeCents > PHP_INT_MAX - $fraction) {
            return null;
        }

        return self::fromRevenueCents($wholeCents + $fraction);
    }

    /** Return centavo values for a previously validated nonnegative total. */
    public static function fromRevenueCents(int $revenueCents): ?array
    {
        if ($revenueCents < 0) {
            return null;
        }

        $cogsCents = self::roundedRatio($revenueCents, 10, 13);
        $grossProfitCents = self::roundedRatio($revenueCents, 3, 13);

        return [
            'revenue_cents' => $revenueCents,
            'recorded_revenue' => self::formatCents($revenueCents),
            'estimated_cogs_cents' => $cogsCents,
            'estimated_gross_profit_cents' => $grossProfitCents,
            'estimated_cogs' => self::formatCents($cogsCents),
            'estimated_gross_profit' => self::formatCents($grossProfitCents),
        ];
    }

    private static function roundedRatio(int $amount, int $numerator, int $denominator): int
    {
        $quotient = intdiv($amount, $denominator);
        $remainder = $amount % $denominator;

        return $quotient * $numerator
            + intdiv($remainder * $numerator + intdiv($denominator, 2), $denominator);
    }

    private static function formatCents(int $cents): string
    {
        return number_format(intdiv($cents, 100), 0, '.', ',')
            .'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
