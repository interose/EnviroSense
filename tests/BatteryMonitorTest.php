<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Lib\BatteryMonitor;
use App\Lib\BatteryStatus;
use PHPUnit\Framework\TestCase;

class BatteryMonitorTest extends TestCase
{
    private const LAUNDRY = ['warn' => 3.33, 'critical' => 3.15, 'cutoff' => 2.90];
    private const INTERVAL_MINUTES = 19;

    /**
     * Daily mean voltages of the laundry sensor before it died on 2026-10-19 08:18.
     */
    private const LAUNDRY_DISCHARGE = [
        '2026-10-12 12:00' => 3.345,
        '2026-10-13 12:00' => 3.341,
        '2026-10-14 12:00' => 3.329,
        '2026-10-15 12:00' => 3.288,
        '2026-10-16 12:00' => 3.219,
        '2026-10-17 12:00' => 3.118,
        '2026-10-18 12:00' => 2.934,
        '2026-10-19 08:00' => 2.350,
    ];

    public function testPlateauIsOk(): void
    {
        $now = new \DateTimeImmutable('2026-11-05 12:00');
        $readings = $this->series(['2026-11-03 12:00' => 3.437, '2026-11-05 12:00' => 3.436]);

        $status = (new BatteryMonitor())->analyse($readings, self::LAUNDRY, $now);

        $this->assertSame(BatteryStatus::OK, $status->status);
    }

    #[DataProvider('laundryTimeline')]
    public function testLaundryDischargeIsDetectedInTime(string $now, string $expected): void
    {
        $now = new \DateTimeImmutable($now);
        $readings = array_values(array_filter(
            $this->series(self::LAUNDRY_DISCHARGE),
            static fn (array $r) => $r['ts'] <= $now,
        ));

        $status = (new BatteryMonitor())->analyse($readings, self::LAUNDRY, $now);

        $this->assertSame($expected, $status->status);
    }

    public static function laundryTimeline(): iterable
    {
        yield 'four and a half days before: still fine' => ['2026-10-14 06:00', BatteryStatus::OK];
        yield 'after the knee: warning' => ['2026-10-15 12:00', BatteryStatus::WARNING];
        yield 'two days before: critical' => ['2026-10-17 12:00', BatteryStatus::CRITICAL];
        yield 'last hours: critical' => ['2026-10-19 08:00', BatteryStatus::CRITICAL];
    }

    public function testDaysLeftIsPredictedFromTheTrend(): void
    {
        $now = new \DateTimeImmutable('2026-10-16 12:00');
        $readings = $this->series(['2026-10-15 12:00' => 3.30, '2026-10-16 12:00' => 3.20]);

        $status = (new BatteryMonitor())->analyse($readings, self::LAUNDRY, $now);

        $this->assertEqualsWithDelta(-0.1, $status->slopePerDay, 0.005);
        $this->assertEqualsWithDelta(3.0, $status->daysLeft, 0.2);
    }

    public function testSingleDipIsSmoothedAway(): void
    {
        $now = new \DateTimeImmutable('2026-11-11 12:00');
        $readings = $this->series(['2026-11-10 12:00' => 3.40, '2026-11-11 12:00' => 3.40]);
        $readings[array_key_last($readings)]['v'] = 3.10;

        $status = (new BatteryMonitor())->analyse($readings, self::LAUNDRY, $now);

        $this->assertSame(BatteryStatus::OK, $status->status);
        $this->assertEqualsWithDelta(3.40, $status->voltage, 0.001);
    }

    public function testSilentSensorIsOffline(): void
    {
        $readings = $this->series(['2026-11-14 12:00' => 3.44, '2026-11-15 12:00' => 3.44]);

        $status = (new BatteryMonitor())->analyse($readings, self::LAUNDRY, new \DateTimeImmutable('2026-11-15 13:30'));

        $this->assertSame(BatteryStatus::OFFLINE, $status->status);
    }

    public function testNoReadingsIsOffline(): void
    {
        $status = (new BatteryMonitor())->analyse([], self::LAUNDRY, new \DateTimeImmutable());

        $this->assertSame(BatteryStatus::OFFLINE, $status->status);
        $this->assertNull($status->voltage);
    }

    /**
     * Readings every 19 minutes, linearly interpolated between the given points.
     *
     * @param array<string, float> $points
     *
     * @return list<array{ts: \DateTimeImmutable, v: float}>
     */
    private function series(array $points): array
    {
        $times = array_map(static fn (string $ts) => (new \DateTimeImmutable($ts))->getTimestamp(), array_keys($points));
        $values = array_values($points);

        $readings = [];
        for ($t = $times[0], $i = 0; $t <= $times[count($times) - 1]; $t += self::INTERVAL_MINUTES * 60) {
            while ($t > $times[$i + 1]) {
                ++$i;
            }
            $ratio = ($t - $times[$i]) / ($times[$i + 1] - $times[$i]);
            $readings[] = [
                'ts' => (new \DateTimeImmutable())->setTimestamp($t),
                'v' => $values[$i] + ($values[$i + 1] - $values[$i]) * $ratio,
            ];
        }

        return $readings;
    }
}
