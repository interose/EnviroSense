<?php

namespace App\Tests\Lib;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Lib\AnkerDailyDto;
use App\Lib\AnkerHourlyDto;
use PHPUnit\Framework\TestCase;

class AnkerDtoTest extends TestCase
{
    public function testDailyFromJsonScalesValuesByHundred(): void
    {
        $dto = AnkerDailyDto::fromJson(json_encode([
            'date' => '2026-12-03',
            'battery_discharge' => 1.23,
            'home_usage' => 4.5,
            'solar_percentage' => 0.37,
            'solar_to_home' => 1.5,
            'battery_to_home' => 0.9,
            'grid_to_battery' => 0.2,
        ]));

        $this->assertSame('2026-12-03', $dto->ts->format('Y-m-d'));
        $this->assertSame(123, $dto->batteryDischarge);
        $this->assertSame(450, $dto->homeUsage);
        $this->assertSame(37, $dto->solarPercentage);
        $this->assertSame(150, $dto->solarToHome);
        $this->assertSame(90, $dto->batteryToHome);
        $this->assertSame(20, $dto->gridToBattery);
    }

    public function testDailyFromJsonDefaultsMissingValuesToZero(): void
    {
        $dto = AnkerDailyDto::fromJson('{"date": "2026-12-03"}');

        $this->assertSame(0, $dto->gridToHome);
        $this->assertSame(0, $dto->solarToHome);
        $this->assertSame(0, $dto->batteryToHome);
        $this->assertSame(0, $dto->gridToBattery);
    }

    public function testDailyFromCsv(): void
    {
        // column 4 is not imported
        $dto = AnkerDailyDto::fromCsv(['2026-12-03', '1.1', '2.2', '3.3', '9.9', '4.4', '5.5', '6.6', '0.5', '0.4']);

        $this->assertSame('2026-12-03', $dto->ts->format('Y-m-d'));
        $this->assertSame(110, $dto->batteryDischarge);
        $this->assertSame(330, $dto->gridToHome);
        $this->assertSame(440, $dto->solarProduction);
        $this->assertSame(40, $dto->solarPercentage);
        $this->assertSame(0, $dto->gridToBattery);
    }

    /**
     * Values like 0.29 are 28.999999999999996 after * 100 and must not be truncated to 28.
     */
    #[DataProvider('floatEdgeCases')]
    public function testDailyValuesAreRoundedNotTruncated(float $input, int $expected): void
    {
        $fields = ['battery_discharge', 'home_usage', 'grid_to_home', 'solar_production', 'battery_charge', 'solar_to_grid',
            'battery_percentage', 'solar_percentage', 'solar_to_home', 'battery_to_home', 'grid_to_battery'];

        $json = AnkerDailyDto::fromJson(json_encode(['date' => '2026-12-03'] + array_fill_keys($fields, $input)));
        $csv = AnkerDailyDto::fromCsv(['2026-12-03', ...array_fill(0, 9, (string) $input)]);

        foreach (['batteryDischarge', 'homeUsage', 'gridToHome', 'solarProduction', 'batteryCharge', 'solarToGrid',
            'batteryPercentage', 'solarPercentage', 'solarToHome', 'batteryToHome', 'gridToBattery'] as $property) {
            $this->assertSame($expected, $json->$property, 'fromJson: '.$property);
        }
        foreach (['batteryDischarge', 'homeUsage', 'gridToHome', 'solarProduction', 'batteryCharge', 'solarToGrid',
            'batteryPercentage', 'solarPercentage'] as $property) {
            $this->assertSame($expected, $csv->$property, 'fromCsv: '.$property);
        }
    }

    public static function floatEdgeCases(): iterable
    {
        yield '0.29' => [0.29, 29];
        yield '0.57' => [0.57, 57];
        yield '1.1' => [1.1, 110];
        yield '4.35' => [4.35, 435];
        yield '9.95' => [9.95, 995];
        yield '0.005 rounds up' => [0.005, 1];
    }

    public function testHourlyFromJson(): void
    {
        $dto = AnkerHourlyDto::fromJson(json_encode([
            'power_unit' => 'W',
            'solar_power_1' => 100,
            'solar_power_4' => '40',
            'battery_soc' => 80,
        ]));

        $this->assertSame('W', $dto->powerUnit);
        $this->assertSame(100, $dto->solarPower1);
        $this->assertSame(0, $dto->solarPower2);
        $this->assertSame(40, $dto->solarPower4);
        $this->assertSame(80, $dto->batterySoc);
        $this->assertEqualsWithDelta(time(), $dto->ts->getTimestamp(), 5);
    }
}
