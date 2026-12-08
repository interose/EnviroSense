<?php

namespace App\Lib;

/**
 * Estimates the battery state of a sensor from its recent voltage readings.
 *
 * Pure logic without I/O: readings in, status out.
 */
class BatteryMonitor
{
    public const OFFLINE_AFTER_MINUTES = 60;

    private const MEDIAN_READINGS = 6;          // ~2h at a 19 min interval
    private const TREND_WINDOW_HOURS = 24;
    private const MIN_TREND_SPAN_HOURS = 6;
    private const MIN_DECLINE_PER_DAY = 0.001;  // flatter than -1 mV/day counts as stable
    private const WARN_DAYS = 3.0;
    private const CRITICAL_DAYS = 1.0;

    /**
     * @param list<array{ts: \DateTimeImmutable, v: float}> $readings   ascending, all <= $now
     * @param array{warn: float, critical: float, cutoff: float} $thresholds
     */
    public function analyse(array $readings, array $thresholds, \DateTimeImmutable $now): BatteryStatus
    {
        if ([] === $readings) {
            return new BatteryStatus(BatteryStatus::OFFLINE, null, null, null, null);
        }

        $last = $readings[array_key_last($readings)];
        $voltage = $this->median(array_column(array_slice($readings, -self::MEDIAN_READINGS), 'v'));
        $slope = $this->trend($readings, $now);

        $daysLeft = null;
        if (null !== $slope && $slope < -self::MIN_DECLINE_PER_DAY) {
            $daysLeft = ($voltage - $thresholds['cutoff']) / -$slope;
        }

        $minutesSilent = ($now->getTimestamp() - $last['ts']->getTimestamp()) / 60;

        $status = match (true) {
            $minutesSilent > self::OFFLINE_AFTER_MINUTES => BatteryStatus::OFFLINE,
            $voltage < $thresholds['critical'], null !== $daysLeft && $daysLeft < self::CRITICAL_DAYS => BatteryStatus::CRITICAL,
            $voltage < $thresholds['warn'], null !== $daysLeft && $daysLeft < self::WARN_DAYS => BatteryStatus::WARNING,
            default => BatteryStatus::OK,
        };

        return new BatteryStatus($status, round($voltage, 3), $slope, $daysLeft, $last['ts']);
    }

    /**
     * Least-squares slope in V/day over the trend window, or null if there is too little data.
     *
     * @param list<array{ts: \DateTimeImmutable, v: float}> $readings
     */
    private function trend(array $readings, \DateTimeImmutable $now): ?float
    {
        $from = $now->getTimestamp() - self::TREND_WINDOW_HOURS * 3600;
        $points = array_values(array_filter($readings, static fn (array $r) => $r['ts']->getTimestamp() >= $from));

        $n = count($points);
        if ($n < 3) {
            return null;
        }

        $t0 = $points[0]['ts']->getTimestamp();
        $span = ($points[$n - 1]['ts']->getTimestamp() - $t0) / 3600;
        if ($span < self::MIN_TREND_SPAN_HOURS) {
            return null;
        }

        $sumX = $sumY = $sumXY = $sumXX = 0.0;
        foreach ($points as $p) {
            $x = ($p['ts']->getTimestamp() - $t0) / 86400; // days
            $y = $p['v'];
            $sumX += $x;
            $sumY += $y;
            $sumXY += $x * $y;
            $sumXX += $x * $x;
        }

        $denominator = $n * $sumXX - $sumX * $sumX;
        if (0.0 === $denominator) {
            return null;
        }

        return ($n * $sumXY - $sumX * $sumY) / $denominator;
    }

    /**
     * @param list<float> $values
     */
    private function median(array $values): float
    {
        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return 0 === $count % 2 ? ($values[$middle - 1] + $values[$middle]) / 2 : $values[$middle];
    }
}
