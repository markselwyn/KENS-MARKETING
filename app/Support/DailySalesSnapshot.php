<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Sale;
use Carbon\CarbonImmutable;

/**
 * Recorded daily totals only. sales.created_at stores local Asia/Manila time.
 * There are no sale-status/refund/void fields in the current sales schema.
 * Match the existing insights' complete-sale checks: positive quantity and a
 * nonnegative recorded amount. Never infer missing days or reprice old sales.
 */
final class DailySalesSnapshot
{
    public function build(?CarbonImmutable $asOf = null): array
    {
        $asOf = ($asOf ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila');
        $days = [];
        $rows = Sale::query()->whereNotNull('created_at')
            ->where('created_at', '<=', $asOf->toDateTimeString())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->select(['created_at', 'total_amount', 'quantity_sold'])->toBase()->cursor();

        foreach ($rows as $row) {
            $key = substr((string) $row->created_at, 0, 10);
            if (!isset($days[$key]) && count($days) === 5) break;
            $amount = (string) $row->total_amount;
            $quantity = filter_var($row->quantity_sold, FILTER_VALIDATE_INT);
            if ($quantity === false || $quantity <= 0
                || !preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/D', $amount, $parts)) continue;
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $key, 'Asia/Manila');
            if (!$date || $date->format('Y-m-d') !== $key) continue;
            $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
            $days[$key] ??= ['date' => $key, 'label' => $date->format('M j, Y'), 'cents' => 0];
            if ($days[$key]['cents'] > PHP_INT_MAX - $cents) {
                throw new \OverflowException('Recorded daily sales total exceeds the supported monetary range.');
            }
            $days[$key]['cents'] += $cents;
        }

        return array_values(array_map(function (array $day): array {
            // Keep integer centavos as strings for exact client-side comparisons.
            $whole = (string) intdiv($day['cents'], 100);
            $fraction = str_pad((string) ($day['cents'] % 100), 2, '0', STR_PAD_LEFT);
            return [
                'date' => $day['date'], 'label' => $day['label'],
                'centavos' => (string) $day['cents'], 'amount' => $whole.'.'.$fraction,
                'formatted_amount' => preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole).'.'.$fraction,
            ];
        }, $days));
    }
}
