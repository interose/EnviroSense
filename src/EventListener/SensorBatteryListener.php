<?php

namespace App\EventListener;

use App\Service\BatteryAlertService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Runs the battery checks after the response was sent to the sensor,
 * so the ESP does not stay awake any longer than before.
 */
#[AsEventListener(event: KernelEvents::TERMINATE)]
class SensorBatteryListener
{
    public const REQUEST_ATTRIBUTE = '_battery_check_mac';

    public function __construct(private BatteryAlertService $batteryAlertService)
    {
    }

    public function __invoke(TerminateEvent $event): void
    {
        $mac = $event->getRequest()->attributes->get(self::REQUEST_ATTRIBUTE);
        if (!is_string($mac) || '' === $mac) {
            return;
        }

        $this->batteryAlertService->onSensorUpdate($mac);
    }
}
