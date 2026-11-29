<?php

namespace App\Service;

use App\Lib\BatteryMonitor;
use App\Lib\BatteryStatus;
use App\Repository\SensorDescriptionRepository;
use App\Repository\SensorRepository;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Notifier\Bridge\Ntfy\NtfyOptions;
use Symfony\Component\Notifier\Message\PushMessage;
use Symfony\Component\Notifier\TexterInterface;

/**
 * Evaluates battery sensors and pushes a notification whenever their state changes.
 */
class BatteryAlertService
{
    private const HISTORY_HOURS = 48;
    private const SWAP_JUMP_VOLTS = 0.05; // office starts only ~0.07V above where it dies
    private const REPEAT_AFTER_HOURS = 12;
    private const CACHE_PREFIX = 'battery_state_';

    private ?array $names = null;

    /**
     * @param array<string, array{warn: float, critical: float, cutoff: float}> $batterySensors
     */
    public function __construct(
        private SensorRepository $sensorRepository,
        private SensorDescriptionRepository $sensorDescriptionRepository,
        private BatteryMonitor $monitor,
        private TexterInterface $texter,
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
        #[Autowire('%app.battery_sensors%')]
        private array $batterySensors,
    ) {
    }

    /**
     * Called after a sensor posted a reading. Never throws.
     */
    public function onSensorUpdate(string $mac): void
    {
        try {
            $now = $this->sensorRepository->getDatabaseNow();

            if ($this->isBatterySensor($mac)) {
                $this->checkSensor($mac, $now);
            }

            // Outage guard: if the poster itself was silent for a while, everyone was (WLAN/server down).
            $timestamps = $this->sensorRepository->getLastTimestamps($mac, $now);
            $previous = $timestamps[1] ?? null;
            if (null === $previous || $this->minutesBetween($previous, $now) > BatteryMonitor::OFFLINE_AFTER_MINUTES) {
                return;
            }

            $this->checkOffline($now, $mac);
        } catch (\Throwable $e) {
            $this->logger->error(sprintf('Battery check failed for %s: %s', $mac, $e->getMessage()));
        }
    }

    /**
     * Full evaluation of one battery sensor, notifies on state change.
     */
    public function checkSensor(string $mac, \DateTimeImmutable $now, bool $dryRun = false): BatteryStatus
    {
        $status = $this->evaluate($mac, $now);
        $this->handle($mac, $status, $now, $dryRun);

        return $status;
    }

    /**
     * Only checks whether battery sensors went silent; their voltage is checked when they post.
     *
     * @return array<string, BatteryStatus> statuses of the sensors that are offline
     */
    public function checkOffline(\DateTimeImmutable $now, ?string $exceptMac = null, bool $dryRun = false): array
    {
        $offline = [];
        foreach (array_keys($this->batterySensors) as $mac) {
            if ($mac === $exceptMac) {
                continue;
            }

            $lastSeen = $this->sensorRepository->getLastTimestamps($mac, $now, 1)[0] ?? null;
            if (null !== $lastSeen && $this->minutesBetween($lastSeen, $now) <= BatteryMonitor::OFFLINE_AFTER_MINUTES) {
                continue;
            }

            $status = new BatteryStatus(BatteryStatus::OFFLINE, $this->getState($mac)['voltage'] ?? null, null, null, $lastSeen);
            $this->handle($mac, $status, $now, $dryRun);
            $offline[$mac] = $status;
        }

        return $offline;
    }

    /**
     * Read-only evaluation, no notification and no state change.
     */
    public function evaluate(string $mac, \DateTimeImmutable $now): BatteryStatus
    {
        $readings = $this->sensorRepository->getVoltageSeries($mac, $now->modify(sprintf('-%d hours', self::HISTORY_HOURS)), $now);

        $status = $this->monitor->analyse($readings, $this->batterySensors[$mac], $now);

        // Silent for longer than the history window: still report when it was last seen.
        if ([] === $readings) {
            $status->lastSeen = $this->sensorRepository->getLastTimestamps($mac, $now, 1)[0] ?? null;
            $status->voltage = $this->getState($mac)['voltage'] ?? null;
        }

        return $status;
    }

    public function sendTestMessage(): void
    {
        $this->push('EnviroSense test', 'Battery alerts are working.', NtfyOptions::PRIORITY_DEFAULT, ['white_check_mark']);
    }

    /**
     * @return array<string, array{warn: float, critical: float, cutoff: float}>
     */
    public function getBatterySensors(): array
    {
        return $this->batterySensors;
    }

    public function getName(string $mac): string
    {
        $this->names ??= $this->sensorDescriptionRepository->getMacHashMap();

        return $this->names[$mac]['name'] ?? $mac;
    }

    public function isBatterySensor(string $mac): bool
    {
        return isset($this->batterySensors[$mac]);
    }

    private function handle(string $mac, BatteryStatus $status, \DateTimeImmutable $now, bool $dryRun): void
    {
        $previous = $this->getState($mac);
        [$newStatus, $message] = $this->decide($previous, $status, $now);

        if ($dryRun) {
            return;
        }

        $notifiedAt = $previous['notifiedAt'] ?? null;
        if (null !== $message) {
            $this->push(...$this->format($mac, $message, $status));
            $notifiedAt = $now->getTimestamp();
        }

        $this->saveState($mac, [
            'status' => $newStatus,
            'voltage' => $status->voltage ?? ($previous['voltage'] ?? null),
            'notifiedAt' => $notifiedAt,
        ]);
    }

    /**
     * @return array{0: string, 1: ?string} the status to store and the kind of message to send (or null)
     */
    private function decide(?array $previous, BatteryStatus $status, \DateTimeImmutable $now): array
    {
        $current = $status->status;

        if (null === $previous) {
            return [$current, BatteryStatus::OK === $current ? null : $current];
        }

        $before = $previous['status'];

        // A clearly higher voltage than last time means a fresh battery.
        if (null !== $status->voltage && null !== ($previous['voltage'] ?? null)
            && $status->voltage - $previous['voltage'] > self::SWAP_JUMP_VOLTS) {
            return [$current, 'replaced'];
        }

        if (BatteryStatus::severity($current) > BatteryStatus::severity($before)) {
            return [$current, $current];
        }

        if (BatteryStatus::OFFLINE === $before && BatteryStatus::OFFLINE !== $current) {
            return [$current, 'online'];
        }

        // Batteries don't recover: keep WARNING/CRITICAL sticky so noise around a threshold doesn't flap.
        if ($current === $before && in_array($current, [BatteryStatus::CRITICAL, BatteryStatus::OFFLINE], true)) {
            $notifiedAt = $previous['notifiedAt'] ?? 0;
            if ($now->getTimestamp() - $notifiedAt >= self::REPEAT_AFTER_HOURS * 3600) {
                return [$current, $current];
            }
        }

        return [$before, null];
    }

    /**
     * @return array{0: string, 1: string, 2: int, 3: list<string>}
     */
    private function format(string $mac, string $kind, BatteryStatus $status): array
    {
        $name = $this->getName($mac);
        $details = $status->describe();

        return match ($kind) {
            BatteryStatus::WARNING => [sprintf('%s: battery low', $name), $details, NtfyOptions::PRIORITY_HIGH, ['battery']],
            BatteryStatus::CRITICAL => [sprintf('%s: battery almost empty', $name), $details, NtfyOptions::PRIORITY_URGENT, ['warning', 'battery']],
            BatteryStatus::OFFLINE => [sprintf('%s: sensor offline', $name), $details ?: 'No readings yet', NtfyOptions::PRIORITY_URGENT, ['rotating_light']],
            'replaced' => [sprintf('%s: battery replaced', $name), $details, NtfyOptions::PRIORITY_LOW, ['white_check_mark']],
            'online' => [sprintf('%s: back online', $name), $details, NtfyOptions::PRIORITY_DEFAULT, ['white_check_mark']],
            default => [sprintf('%s: battery %s', $name, $kind), $details, NtfyOptions::PRIORITY_DEFAULT, []],
        };
    }

    /**
     * @param list<string> $tags
     */
    private function push(string $title, string $body, int $priority, array $tags): void
    {
        $options = (new NtfyOptions())
            ->setTitle($title)
            ->setMessage($body)
            ->setPriority($priority)
            ->setTags($tags);

        $this->texter->send(new PushMessage($title, $body, $options));
        $this->logger->info(sprintf('Battery notification: %s - %s', $title, $body));
    }

    private function getState(string $mac): ?array
    {
        $item = $this->cache->getItem(self::CACHE_PREFIX.$this->cacheKey($mac));

        return $item->isHit() ? $item->get() : null;
    }

    private function saveState(string $mac, array $state): void
    {
        $item = $this->cache->getItem(self::CACHE_PREFIX.$this->cacheKey($mac));
        $this->cache->save($item->set($state));
    }

    private function cacheKey(string $mac): string
    {
        return str_replace(':', '', $mac);
    }

    private function minutesBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): float
    {
        return ($to->getTimestamp() - $from->getTimestamp()) / 60;
    }
}
