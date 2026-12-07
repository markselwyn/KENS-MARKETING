<?php

namespace App\Support;

use App\Models\Sale;
use App\Support\MarkupBasedEstimate;
use Carbon\CarbonImmutable;

/**
 * Recorded revenue and historical profit availability for the Reports trend.
 *
 * Existing sales.created_at values are local Asia/Manila transaction timestamps.
 * Historical imports retain that original date; upload timestamps must not
 * replace transaction dates. Import idempotency belongs to the import workflow.
 * Historical costs and verified recording coverage are currently unavailable;
 * neither is inferred.
 */
class ReportsRevenueTrend
{
    public const PRESENTATION_PERIODS = [
        'jan_jun_2026' => 'January – June 2026',
        'jul_dec_2026' => 'July – December 2026',
    ];

    public function buildForPeriod(string $period, ?CarbonImmutable $asOf = null): array
    {
        if (!array_key_exists($period, self::PRESENTATION_PERIODS)) {
            throw new \InvalidArgumentException('Unknown revenue trend period.');
        }

        return $this->build($asOf, $period);
    }

    public function build(?CarbonImmutable $asOf = null, ?string $period = null): array
    {
        $asOf = ($asOf ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila')->startOfSecond();
        $fixedPeriod = $period !== null;
        $start = $fixedPeriod
            ? CarbonImmutable::create(2026, $period === 'jan_jun_2026' ? 1 : 7, 1, 0, 0, 0, 'Asia/Manila')
            : $asOf->startOfMonth()->subMonths(5);
        $rangeEnd = $fixedPeriod ? $start->addMonths(6)->subSecond() : $asOf;
        $queryEnd = $asOf->lessThan($rangeEnd) ? $asOf : $rangeEnd;
        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $start->addMonths($i);
            $key = $month->format('Y-m');
            $future = $fixedPeriod && $month->greaterThan($asOf);
            $partial = $fixedPeriod
                ? $key === $asOf->format('Y-m') && $asOf->lessThan($month->endOfMonth())
                : $i === 5;
            $months[$key] = [
                'key' => $key,
                'label' => $month->format('M Y').($partial ? ' (partial)' : ($future ? ' (future)' : '')),
                'start' => $month->toDateTimeString(),
                'end' => ($partial ? $asOf : $month->endOfMonth())->toDateTimeString(),
                'partial' => $partial,
                'future' => $future,
                'coverage' => 'unverified',
                'records' => 0,
                'invalid_records' => 0,
                'negative_records' => 0,
                'cents' => 0,
            ];
        }

        // Read recorded amounts directly: current product prices are irrelevant.
        // Local timestamp boundaries match the application's existing date contract.
        $rows = Sale::query()->where('created_at', '>=', $start->toDateTimeString())
            ->where('created_at', '<=', $queryEnd->toDateTimeString())
            ->select(['created_at', 'total_amount'])->toBase()->cursor();
        foreach ($rows as $row) {
            $key = substr((string) $row->created_at, 0, 7);
            if (!isset($months[$key])) {
                continue;
            }
            $month = &$months[$key];
            $month['records']++;
            $amount = (string) $row->total_amount;
            if (!preg_match('/^(-?)(\d{1,8})(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
                $month['invalid_records']++;
                unset($month);
                continue;
            }
            // Integer centavos prevent floating-point aggregation drift.
            $cents = ((int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0'));
            if ($parts[1] === '-') {
                $month['negative_records']++;
                $cents = -$cents;
            }
            if (abs($month['cents']) > 9007199254740991 - abs($cents)) {
                $month['invalid_records']++;
            } else {
                $month['cents'] += $cents;
            }
            unset($month);
        }

        $values = [];
        $estimatedValues = [];
        foreach ($months as &$month) {
            // A completed empty month has zero *recorded* revenue, although
            // recording coverage is still unverified. Future months stay blank.
            $known = $month['invalid_records'] === 0
                && ($fixedPeriod ? !$month['future'] : $month['records'] > 0);
            $month['state'] = $month['future'] ? 'future'
                : ($month['invalid_records'] > 0 ? 'invalid'
                    : ($month['records'] > 0 ? 'recorded' : ($fixedPeriod ? 'no_recorded_sales' : 'unknown')));
            $month['amount'] = $known ? number_format($month['cents'] / 100, 2, '.', '') : null;
            $month['description'] = match ($month['state']) {
                'recorded' => 'Recorded revenue; coverage unverified.',
                'invalid' => 'Recorded amounts could not be totalled reliably; coverage unverified.',
                'future' => 'Future month; no revenue or estimate is displayed.',
                'no_recorded_sales' => $month['partial']
                    ? 'No sales recorded so far this month; coverage unverified.'
                    : 'No sales recorded in this completed month; coverage unverified.',
                default => 'No sales recorded; coverage unknown.',
            };
            $values[] = $known ? $month['cents'] / 100 : null;
            // This is an approximation assuming regular-price sales. Discounts
            // may make it too high; any negative transaction makes the estimate
            // unavailable because its treatment is not defined by current rules.
            $estimate = $known && $month['negative_records'] === 0
                ? MarkupBasedEstimate::fromRevenueCents($month['cents'])
                : null;
            $estimatedValues[] = $estimate === null ? null : $estimate['estimated_gross_profit_cents'] / 100;
            $month['estimated_cogs'] = $estimate['estimated_cogs'] ?? null;
            $month['estimated_gross_profit'] = $estimate['estimated_gross_profit'] ?? null;
            $month['estimate_status'] = $estimate === null ? 'unavailable' : 'assumption_based';
            unset($month['cents']);
        }
        unset($month);

        $undated = Sale::query()->whereNull('created_at')->count();
        $hasPartial = count(array_filter($months, fn (array $month) => $month['partial'])) > 0;
        $hasFuture = count(array_filter($months, fn (array $month) => $month['future'])) > 0;
        return [
            'range' => $start->format('M Y').' – '.$rangeEnd->format('M Y'),
            'period' => $period,
            'as_of' => $asOf->format('M j, Y, g:i A').' Asia/Manila',
            'months' => array_values($months),
            'series' => [
                ['key' => 'revenue', 'label' => 'Recorded Revenue (₱)', 'values' => $values],
                ['key' => 'estimated_gross_profit', 'label' => 'Estimated Gross Profit (assumption)', 'values' => $estimatedValues, 'estimated' => true,
                    'available' => count(array_filter($estimatedValues, fn ($value) => $value !== null)) > 0],
            ],
            'profit_note' => 'Estimate = recorded revenue × 30/130 at regular price. Discounts may make it too high; negative or invalid periods are unavailable.',
            'assumption' => '30% markup on supplier cost; estimated COGS = revenue × 100/130 and estimated gross profit = revenue × 30/130.',
            'has_data' => count(array_filter($values, fn ($value) => $value !== null)) > 0,
            'undated_records' => $undated,
            'note' => ($fixedPeriod
                ? 'Recorded totals only; historical coverage is unverified. Empty completed months show zero recorded sales, not verified zero business activity.'
                    .($hasPartial ? ' The current month is partial.' : '')
                    .($hasFuture ? ' Future months are blank.' : '')
                : 'Recorded totals only; historical coverage is unverified. The current month is partial. Gaps mean unknown data, not confirmed zero sales.')
                .($undated ? ' '.$undated.' undated record(s) cannot be assigned to a month.' : ''),
        ];
    }
}
