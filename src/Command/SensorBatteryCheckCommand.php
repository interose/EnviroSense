<?php

namespace App\Command;

use App\Lib\BatteryStatus;
use App\Repository\SensorRepository;
use App\Service\BatteryAlertService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:sensor:battery-check',
    description: 'Shows the battery state of the sensors and sends notifications on changes',
)]
class SensorBatteryCheckCommand extends Command
{
    public function __construct(
        private BatteryAlertService $batteryAlertService,
        private SensorRepository $sensorRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show the state, send nothing and store nothing')
            ->addOption('now', null, InputOption::VALUE_REQUIRED, 'Evaluate as of this moment, e.g. "2026-10-16 12:00" (implies --dry-run)')
            ->addOption('test', null, InputOption::VALUE_NONE, 'Send a test notification')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('test')) {
            $this->batteryAlertService->sendTestMessage();
            $io->success('Test notification sent.');

            return Command::SUCCESS;
        }

        $nowOption = $input->getOption('now');
        $now = $nowOption ? new \DateTimeImmutable($nowOption) : $this->sensorRepository->getDatabaseNow();
        $dryRun = $input->getOption('dry-run') || null !== $nowOption;

        $rows = [];
        foreach (array_keys($this->batteryAlertService->getBatterySensors()) as $mac) {
            $status = $this->batteryAlertService->checkSensor($mac, $now, $dryRun);
            $rows[] = [
                $this->batteryAlertService->getName($mac),
                $mac,
                $this->colorize($status->status),
                null !== $status->voltage ? sprintf('%.3f', $status->voltage) : '-',
                null !== $status->slopePerDay ? sprintf('%+d', (int) round($status->slopePerDay * 1000)) : '-',
                null !== $status->daysLeft ? sprintf('%.1f', $status->daysLeft) : '-',
                $status->lastSeen?->format('Y-m-d H:i') ?? '-',
            ];
        }

        $io->title(sprintf('Battery state at %s%s', $now->format('Y-m-d H:i'), $dryRun ? ' (dry run)' : ''));
        $io->table(['Sensor', 'MAC', 'Status', 'Voltage', 'mV/day', 'Days left', 'Last seen'], $rows);

        return Command::SUCCESS;
    }

    private function colorize(string $status): string
    {
        $color = match ($status) {
            BatteryStatus::OK => 'green',
            BatteryStatus::WARNING => 'yellow',
            default => 'red',
        };

        return sprintf('<fg=%s>%s</>', $color, strtoupper($status));
    }
}
