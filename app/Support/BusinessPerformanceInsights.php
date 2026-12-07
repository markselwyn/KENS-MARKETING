<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Sale;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Recorded revenue only; no inferred missing sales, costs, refunds or expenses.
 *
 * HIGH-PRIORITY SEPARATE ISSUE: ReportsController's existing trend calls revenue
 * minus 70% of current product prices "Net Profit". It is neither historical
 * COGS nor net profit. Correct separately; this feature never uses that formula.
 */
final class BusinessPerformanceInsights
{
    public static function timeframes(?CarbonImmutable $asOf = null): array
    {
        $now = ($asOf ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila');
        return array_merge(['today', 'this_week', 'this_month', 'last_month'],
            array_map(fn (int $quarter) => 'q'.$quarter, range(1, $now->quarter)));
    }

    public function build(string $timeframe, ?CarbonImmutable $asOf = null): array
    {
        $now = ($asOf ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila')->startOfSecond();
        if (!in_array($timeframe, self::timeframes($now), true)) {
            throw new InvalidArgumentException('Unsupported reporting timeframe.');
        }
        [$start, $end, $previousStart, $previousEnd, $label] = $this->calendarPeriods($timeframe, $now);
        // Exclusive upper boundaries include the current recorded second, never a future second.
        $partial = $now->addSecond()->lt($end);
        $capped = false;
        if ($partial) {
            $elapsed = (int) $start->diffInSeconds($now->addSecond());
            $previousDuration = (int) $previousStart->diffInSeconds($previousEnd);
            $capped = $elapsed > $previousDuration;
            $length = min($elapsed, $previousDuration);
            $end = $start->addSeconds($length);
            $previousEnd = $previousStart->addSeconds($length);
        }

        $current = $this->recordedRevenue($start, $end);
        $previous = $this->recordedRevenue($previousStart, $previousEnd);
        $undated = Sale::query()->whereNull('created_at')->exists();
        $percentage = null;
        $status = 'insufficient';
        $currentMoney = $current['amount'] === null ? null : $this->amount($current['amount']);
        $previousMoney = $previous['amount'] === null ? null : $this->amount($previous['amount']);
        if ($undated || !$current['valid'] || !$previous['valid']) {
            $message = 'Revenue comparison unavailable: undated, incomplete or negative sale records require review. No refund or void rules are recorded.';
        } elseif (!$current['count'] || !$previous['count']) {
            $message = 'Insufficient recorded sales for a reliable comparison. '
                .'Selected period: PHP '.$this->display($current['amount']).'; preceding period: PHP '.$this->display($previous['amount'])
                .'. A period without records does not confirm zero business activity.';
        } elseif ($previous['amount'] === 0) {
            $message = 'Selected recorded revenue: PHP '.$this->display($current['amount'])
                .'; preceding recorded revenue: PHP 0.00. Percentage change is unavailable because preceding revenue is zero.';
            if ($current['amount'] === 0) {
                $status = 'stable';
                $message = 'Recorded revenue remained PHP 0.00 in both comparison periods. Percentage change is undefined against zero.';
            }
        } else {
            $difference = $current['amount'] - $previous['amount'];
            $percentage = $difference / $previous['amount'] * 100;
            $status = $difference > 0 ? 'growth' : ($difference < 0 ? 'decline' : 'stable');
            if ($difference === 0) {
                $message = 'Recorded revenue remained unchanged at PHP '.$this->display($current['amount']).' compared with the preceding period.';
            } else {
                $change = abs($percentage) < .01 ? 'less than 0.01' : number_format(abs($percentage), 2);
                $message = 'Recorded revenue '.($difference > 0 ? 'increased' : 'decreased').' by '.$change
                    .'% to PHP '.$this->display($current['amount']).' from PHP '.$this->display($previous['amount']).'.';
            }
        }

        $currentRange = $start->format('M j, Y H:i:s').' to '.$end->subSecond()->format('M j, Y H:i:s');
        $previousRange = $previousStart->format('M j, Y H:i:s').' to '.$previousEnd->subSecond()->format('M j, Y H:i:s');
        $coverage = $partial ? 'Partial period: matching elapsed time.' : 'Complete calendar periods.';
        if ($capped) {
            $coverage .= ' Both windows are capped to the shorter preceding period; later selected-period sales are outside this comparison.';
        }

        return [
            'period' => [
                'timeframe' => $timeframe, 'label' => $label, 'timezone' => 'Asia/Manila',
                'as_of' => $now->toIso8601String(), 'complete' => !$partial, 'comparison_capped' => $capped,
                'current_start' => $start->toDateTimeString(), 'current_end' => $end->subSecond()->toDateTimeString(),
                'previous_start' => $previousStart->toDateTimeString(), 'previous_end' => $previousEnd->subSecond()->toDateTimeString(),
                'summary' => $label.'. '.$coverage,
                'range_label' => 'Selected: '.$currentRange.'. Previous: '.$previousRange.'. Asia/Manila.',
            ],
            'revenue' => [
                'status' => $status, 'message' => $message, 'percentage_change' => $percentage,
                'current_amount' => $currentMoney, 'previous_amount' => $previousMoney,
                'current_records' => $current['count'], 'previous_records' => $previous['count'],
            ],
            'profitability' => [
                'status' => 'insufficient',
                'message' => 'Insufficient historical cost data to calculate gross profit, gross profit margin or a reliable period comparison. Sales have no recorded cost-of-goods snapshots.',
                'gross_profit' => null, 'gross_profit_margin' => null,
            ],
            'limitations' => 'Recorded transactions only; recording coverage is unverified. Missing dates are not invented sales or confirmed zero activity. No refund/void status, historical COGS or operating-expense records are available.',
        ];
    }

    private function calendarPeriods(string $timeframe, CarbonImmutable $now): array
    {
        if ($timeframe === 'today') {
            $start = $now->startOfDay();
            return [$start, $start->addDay(), $start->subDay(), $start, 'Today'];
        }
        if ($timeframe === 'this_week') {
            $start = $now->startOfWeek(CarbonImmutable::MONDAY);
            return [$start, $start->addWeek(), $start->subWeek(), $start, 'This Week'];
        }
        if (in_array($timeframe, ['this_month', 'last_month'], true)) {
            $start = $now->startOfMonth();
            if ($timeframe === 'last_month') $start = $start->subMonthNoOverflow();
            return [$start, $start->addMonthNoOverflow(), $start->subMonthNoOverflow(), $start,
                $timeframe === 'this_month' ? 'This Month' : $start->format('F Y')];
        }
        $quarter = (int) substr($timeframe, 1);
        $start = CarbonImmutable::create($now->year, ($quarter - 1) * 3 + 1, 1, 0, 0, 0, 'Asia/Manila');
        return [$start, $start->addMonths(3), $start->subMonths(3), $start, 'Quarter '.$quarter.' '.$now->year];
    }

    private function recordedRevenue(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $amount = 0;
        $count = 0;
        $valid = true;
        foreach (Sale::query()->where('created_at', '>=', $start->toDateTimeString())
            ->where('created_at', '<', $end->toDateTimeString())
            ->select(['total_amount', 'quantity_sold'])->cursor() as $sale) {
            $count++;
            $value = (string) $sale->getRawOriginal('total_amount');
            $quantity = filter_var($sale->getRawOriginal('quantity_sold'), FILTER_VALIDATE_INT);
            if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value) || $quantity === false || $quantity <= 0) {
                $valid = false;
                continue;
            }
            [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
            $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
            if ($amount > PHP_INT_MAX - $cents) {
                $valid = false;
                continue;
            }
            $amount += $cents;
        }
        return ['amount' => $valid ? $amount : null, 'count' => $count, 'valid' => $valid];
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function display(int $cents): string
    {
        return number_format($cents / 100, 2);
    }
}
