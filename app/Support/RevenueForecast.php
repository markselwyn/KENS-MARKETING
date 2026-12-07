<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Sale;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use OverflowException;
use Throwable;

/** Provisional recorded-revenue baseline over complete calendar days. */
final class RevenueForecast
{
    private const MAX_CENTAVOS = 1_000_000_000_000_000;

    public function fromSales(?CarbonImmutable $asOf = null): array
    {
        $asOf = ($asOf ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila');
        try {
            // No product join: current product prices never rewrite historical revenue.
            // Include today's recorded sales up to this snapshot, but never future sales.
            $rows = Sale::query()->where('created_at', '<=', $asOf->toDateTimeString())
                ->selectRaw('DATE(created_at) AS sale_day, SUM(total_amount) AS revenue')
                ->groupByRaw('DATE(created_at)')->orderBy('sale_day')->get();

            return $this->forecast($rows->pluck('revenue', 'sale_day')->all(), $asOf);
        } catch (Throwable $exception) {
            report($exception);
            return $this->unavailable($asOf);
        }
    }

    /** Missing dates remain unknown; an explicit zero is a recorded observation. */
    public function forecast(array $dailyTotals, CarbonImmutable $asOf): array
    {
        $today = $asOf->setTimezone('Asia/Manila')->startOfDay();
        try {
            $daily = [];
            foreach ($dailyTotals as $date => $amount) {
                $parsed = CarbonImmutable::createFromFormat('!Y-m-d', (string) $date, 'Asia/Manila');
                if (!$parsed || $parsed->format('Y-m-d') !== (string) $date) {
                    throw new InvalidArgumentException('Invalid revenue observation date.');
                }
                if ($parsed <= $today) {
                    $daily[$date] = $this->centavos($amount);
                }
            }
            ksort($daily);
            return $this->result($daily, $today, $daily ? 'ready' : 'empty');
        } catch (Throwable $exception) {
            return $this->unavailable($today);
        }
    }

    public function unavailable(?CarbonImmutable $asOf = null): array
    {
        return $this->result([], ($asOf ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila')->startOfDay(), 'unavailable');
    }

    private function centavos(mixed $value): int
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0
            || (float) $value >= self::MAX_CENTAVOS / 100) {
            throw new InvalidArgumentException('Unsafe revenue amount.');
        }
        return (int) round((float) $value * 100);
    }

    private function result(array $daily, CarbonImmutable $today, string $status): array
    {
        $quarter = $today->startOfQuarter()->addMonths(3);
        $ranges = [
            '7days' => [$today->addDay(), $today->addDays(7)],
            '30days' => [$today->addDay(), $today->addDays(30)],
            'quarter' => [$quarter, $quarter->endOfQuarter()->startOfDay()],
        ];
        $periods = [];
        foreach ($ranges as $id => [$start, $end]) {
            $days = (int) $start->diffInDays($end) + 1;
            $windowDays = $id === 'quarter' ? 90 : $days;
            // Today is partial. Train on the latest complete calendar days.
            $historyEnd = $today->subDay();
            $historyStart = $historyEnd->subDays($windowDays - 1);
            $observed = array_filter($daily, static fn ($date) => $date >= $historyStart->toDateString()
                && $date <= $historyEnd->toDateString(), ARRAY_FILTER_USE_KEY);
            $count = count($observed);
            $sum = 0;
            foreach ($observed as $cents) {
                if ($cents > self::MAX_CENTAVOS - $sum) {
                    throw new OverflowException('Recorded revenue exceeds safe currency precision.');
                }
                $sum += $cents;
            }
            // Missing dates add no *recorded* revenue to the calendar-day
            // arithmetic; they remain unknown business activity on the chart.
            $complete = $count === $windowDays;
            $forecastAvailable = $status === 'ready' && $count > 0 && $sum > 0;
            $forecastCents = $forecastAvailable ? (int) round($sum * $days / $windowDays) : null;
            if ($forecastCents !== null && $forecastCents > self::MAX_CENTAVOS) {
                throw new OverflowException('Forecast total exceeds safe currency precision.');
            }
            $average = $count ? $sum / $windowDays / 100 : null;
            $historical = [
                'start' => $historyStart->toDateString(), 'end' => $historyEnd->toDateString(),
                'recordedStart' => array_key_first($observed), 'recordedEnd' => array_key_last($observed),
                'windowDays' => $windowDays, 'recordedDays' => $count, 'complete' => $complete,
                'actualTotal' => $count ? $sum / 100 : null, 'averageDailyRevenue' => $average,
                'limited' => !$complete, 'provisional' => $forecastAvailable && !$complete,
                'olderHistory' => $count === 0 && !empty($daily),
                'includesToday' => array_key_exists($today->toDateString(), $daily),
            ];
            $dates = $labels = $actual = $predicted = [];
            // Show today's partial observation, but never use it for training.
            // Missing dates and the lead-in to next quarter remain gaps.
            $chartStart = $historyStart;
            for ($day = $chartStart; $day <= $end; $day = $day->addDay()) {
                $date = $day->toDateString();
                $dates[] = $date;
                $labels[] = $day->format('M j, Y');
                $actual[] = $day <= $today && array_key_exists($date, $daily) ? $daily[$date] / 100 : null;
                $predicted[] = $forecastAvailable && $day >= $start ? $average : null;
            }
            $rangeLabel = $start->format('M j, Y').' – '.$end->format('M j, Y');
            $total = $forecastCents === null ? null : $forecastCents / 100;
            $chart = $this->chartBuckets($daily, $historyStart, $historyEnd, $start, $end,
                $id === '7days' ? 1 : ($id === '30days' ? 7 : 14), $sum, $windowDays, $forecastAvailable);
            $explanation = $status === 'unavailable'
                ? 'Revenue forecasting is unavailable because the sales data could not be safely evaluated. The other DSS tools remain available.'
                : ($status === 'empty' ? 'No sales records available yet.'
                    : ($forecastAvailable
                        ? 'Provisional recorded-data forecast: recorded revenue over '.$windowDays.' completed calendar days, '.$historical['start'].' through '.$historical['end'].', divided by '.$windowDays.' and projected over '.$days.' future days. Missing records may affect accuracy.'
                        : 'Insufficient usable recorded revenue in the preceding '.$windowDays.' completed calendar days; no numerical projection is shown.'));
            $periods[$id] = [
                'start' => $start->toDateString(), 'end' => $end->toDateString(), 'days' => $days,
                'rangeLabel' => $rangeLabel, 'dates' => $dates, 'labels' => $labels,
                'actual' => $actual, 'predicted' => $predicted, 'total' => $total,
                'chart' => $chart,
                'forecastAvailable' => $forecastAvailable,
                'chartHistory' => ['start' => $chartStart->toDateString(),
                    'end' => $historyEnd->toDateString(), 'missingAsZero' => false],
                'historical' => $historical, 'explanation' => $explanation,
            ];
        }
        return [
            'history' => ['dates' => array_keys($daily),
                'amounts' => array_values(array_map(static fn ($cents) => $cents / 100, $daily))],
            'status' => $status, 'asOf' => $today->toDateString(), 'timezone' => 'Asia/Manila',
            'periods' => $periods,
            'limitations' => 'Missing transaction dates add zero recorded revenue to the calendar-day arithmetic, but remain unknown business activity, not confirmed zero-sales days. '
                .'Today is partial and excluded from the baseline. Incomplete recording coverage may make the provisional forecast inaccurate. '
                .'All recorded amounts, including large and repeated sales, remain included; large transactions may strongly affect the average. '
                .'This flat baseline is not a validated prediction. No void/refund exclusion rules exist in the current sales workflow.',
        ];
    }

    /** Exact recorded bucket totals; forecast buckets partition the existing calendar-day estimate. */
    private function chartBuckets(array $daily, CarbonImmutable $historyStart, CarbonImmutable $historyEnd,
        CarbonImmutable $forecastStart, CarbonImmutable $forecastEnd, int $bucketDays, int $sum,
        int $windowDays, bool $forecastAvailable): array
    {
        $buckets = [];
        for ($day = $historyStart; $day <= $historyEnd; $day = $bucketEnd->addDay()) {
            $bucketEnd = $day->addDays($bucketDays - 1);
            if ($bucketEnd > $historyEnd) $bucketEnd = $historyEnd;
            $cents = $recordedDays = 0;
            for ($date = $day; $date <= $bucketEnd; $date = $date->addDay()) {
                $key = $date->toDateString();
                if (array_key_exists($key, $daily)) {
                    $cents += $daily[$key];
                    $recordedDays++;
                }
            }
            $buckets[] = ['kind' => 'recorded', 'start' => $day->toDateString(),
                'end' => $bucketEnd->toDateString(), 'days' => (int) $day->diffInDays($bucketEnd) + 1,
                'recordedDays' => $recordedDays, 'amount' => $recordedDays ? $cents / 100 : null];
        }
        $historyEndIndex = count($buckets) - 1;
        for ($day = $historyEnd->addDay(); $day < $forecastStart; $day = $bucketEnd->addDay()) {
            $bucketEnd = $day->addDays($bucketDays - 1);
            if ($bucketEnd >= $forecastStart) $bucketEnd = $forecastStart->subDay();
            $buckets[] = ['kind' => 'gap', 'start' => $day->toDateString(),
                'end' => $bucketEnd->toDateString(), 'days' => (int) $day->diffInDays($bucketEnd) + 1,
                'recordedDays' => null, 'amount' => null];
        }
        $forecastStartIndex = count($buckets);
        $elapsed = $allocated = 0;
        for ($day = $forecastStart; $day <= $forecastEnd; $day = $bucketEnd->addDay()) {
            $bucketEnd = $day->addDays($bucketDays - 1);
            if ($bucketEnd > $forecastEnd) $bucketEnd = $forecastEnd;
            $length = (int) $day->diffInDays($bucketEnd) + 1;
            $elapsed += $length;
            $roundedCumulative = $forecastAvailable ? (int) round($sum * $elapsed / $windowDays) : 0;
            $amount = $forecastAvailable ? ($roundedCumulative - $allocated) / 100 : null;
            $allocated = $roundedCumulative;
            $buckets[] = ['kind' => 'forecast', 'start' => $day->toDateString(),
                'end' => $bucketEnd->toDateString(), 'days' => $length,
                'recordedDays' => null, 'amount' => $amount];
        }
        return [
            'bucketDays' => $bucketDays, 'historyEndIndex' => $historyEndIndex,
            'forecastStartIndex' => $forecastStartIndex, 'buckets' => $buckets,
            'labels' => array_map(static fn ($bucket) => $bucket['start'], $buckets),
            'actual' => array_map(static fn ($bucket) => $bucket['kind'] === 'recorded' ? $bucket['amount'] : null, $buckets),
            'predicted' => array_map(static fn ($bucket) => $bucket['kind'] === 'forecast' ? $bucket['amount'] : null, $buckets),
        ];
    }
}
