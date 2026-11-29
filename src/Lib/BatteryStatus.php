<?php

namespace App\Lib;

class BatteryStatus
{
    public const OK = 'ok';
    public const WARNING = 'warning';
    public const CRITICAL = 'critical';
    public const OFFLINE = 'offline';

    private const SEVERITY = [
        self::OK => 0,
        self::WARNING => 1,
        self::CRITICAL => 2,
        self::OFFLINE => 3,
    ];

    public function __construct(
        public string $status,
        public ?float $voltage,
        public ?float $slopePerDay,
        public ?float $daysLeft,
        public ?\DateTimeImmutable $lastSeen,
    ) {
    }

    public static function severity(string $status): int
    {
        return self::SEVERITY[$status] ?? 0;
    }

    public function describe(): string
    {
        $parts = [];
        if (null !== $this->voltage) {
            $parts[] = sprintf('%.3fV', $this->voltage);
        }
        if (null !== $this->slopePerDay) {
            $parts[] = sprintf('%+d mV/day', (int) round($this->slopePerDay * 1000));
        }
        if (null !== $this->daysLeft) {
            $parts[] = $this->daysLeft <= 0 ? 'below cutoff' : sprintf('≈%.1f days left', $this->daysLeft);
        }
        if (self::OFFLINE === $this->status && null !== $this->lastSeen) {
            $parts[] = sprintf('last seen %s', $this->lastSeen->format('d.m. H:i'));
        }

        return implode(', ', $parts);
    }
}
