<?php

namespace App\Tests\Lib;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Lib\DewPointDto;
use App\Lib\TimeToHumanReadable;
use PHPUnit\Framework\TestCase;

class SmallHelpersTest extends TestCase
{
    #[DataProvider('durations')]
    public function testTimeToHumanReadable(int $secondsAgo, string $expected): void
    {
        $time = (new \DateTimeImmutable())->setTimestamp(time() - $secondsAgo);

        $this->assertSame($expected, TimeToHumanReadable::generate($time));
    }

    public static function durations(): iterable
    {
        yield 'just now' => [5, 'for a few seconds'];
        yield 'seconds' => [30, 'for 30 seconds'];
        yield 'one minute' => [60, 'for 1 minute'];
        yield 'minutes' => [600, 'for 10 minutes'];
        yield 'hours' => [7200, 'for 2 hours'];
    }

    public function testTimeToHumanReadableFallsBackToDate(): void
    {
        $time = new \DateTimeImmutable('2020-01-02 03:04:05');

        $this->assertSame('02.01.2020 03:04:05', TimeToHumanReadable::generate($time));
    }

    public function testDewPointDtoMapsSensorKeys(): void
    {
        $dto = DewPointDto::hydrateFromArray([
            'te1' => 21.0, 'h1' => 50.0, 'dp1' => 10.2,
            'te2' => 5.0, 'h2' => 80.0, 'dp2' => 1.9,
            'vent' => 'on',
        ]);

        $this->assertSame(21.0, $dto->insideTemperature);
        $this->assertSame(10.2, $dto->insideDewPoint);
        $this->assertSame(5.0, $dto->outsideTemperature);
        $this->assertSame(80.0, $dto->outsideHumidity);
        $this->assertSame('On', $dto->ventilation);
    }

    public function testDewPointDtoDefaults(): void
    {
        $dto = DewPointDto::hydrateFromArray([]);

        $this->assertSame(0.0, $dto->insideTemperature);
        $this->assertSame('Off', $dto->ventilation);
    }
}
