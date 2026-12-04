<?php

namespace App\Entity\Anker;

use App\Repository\Anker\HourlyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One reading of the whole PV system (3 Solarbank 2 Pro, combiner box, smart meter), about every 15 minutes.
 * The power values roughly balance: solar + discharge + grid_to_home = home_load + charge + solar_to_grid.
 */
#[ORM\Entity(repositoryClass: HourlyRepository::class), ORM\Table(name: 'anker_hourly')]
class Hourly
{
    #[ORM\Id]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $ts = null;

    /** total PV output (W) */
    #[ORM\Column]
    private ?int $solarPower = null;

    /** power going to the house (W) */
    #[ORM\Column]
    private ?int $homeLoad = null;

    /** into the batteries (W) */
    #[ORM\Column]
    private ?int $batteryChargePower = null;

    /** out of the batteries (W) */
    #[ORM\Column]
    private ?int $batteryDischargePower = null;

    /** bought from the grid (W) */
    #[ORM\Column]
    private ?int $gridToHome = null;

    /** fed into the grid (W) */
    #[ORM\Column]
    private ?int $solarToGrid = null;

    /** charge level of all batteries (%) */
    #[ORM\Column]
    private ?int $batterySoc = null;

    /** stored energy of all batteries (Wh) */
    #[ORM\Column]
    private ?int $batteryEnergy = null;

    public function getTs(): ?\DateTimeImmutable
    {
        return $this->ts;
    }

    public function getSolarPower(): ?int
    {
        return $this->solarPower;
    }

    public function setSolarPower(int $solarPower): static
    {
        $this->solarPower = $solarPower;

        return $this;
    }

    public function getHomeLoad(): ?int
    {
        return $this->homeLoad;
    }

    public function setHomeLoad(int $homeLoad): static
    {
        $this->homeLoad = $homeLoad;

        return $this;
    }

    public function getBatteryChargePower(): ?int
    {
        return $this->batteryChargePower;
    }

    public function setBatteryChargePower(int $batteryChargePower): static
    {
        $this->batteryChargePower = $batteryChargePower;

        return $this;
    }

    public function getBatteryDischargePower(): ?int
    {
        return $this->batteryDischargePower;
    }

    public function setBatteryDischargePower(int $batteryDischargePower): static
    {
        $this->batteryDischargePower = $batteryDischargePower;

        return $this;
    }

    public function getGridToHome(): ?int
    {
        return $this->gridToHome;
    }

    public function setGridToHome(int $gridToHome): static
    {
        $this->gridToHome = $gridToHome;

        return $this;
    }

    public function getSolarToGrid(): ?int
    {
        return $this->solarToGrid;
    }

    public function setSolarToGrid(int $solarToGrid): static
    {
        $this->solarToGrid = $solarToGrid;

        return $this;
    }

    public function getBatterySoc(): ?int
    {
        return $this->batterySoc;
    }

    public function setBatterySoc(int $batterySoc): static
    {
        $this->batterySoc = $batterySoc;

        return $this;
    }

    public function getBatteryEnergy(): ?int
    {
        return $this->batteryEnergy;
    }

    public function setBatteryEnergy(int $batteryEnergy): static
    {
        $this->batteryEnergy = $batteryEnergy;

        return $this;
    }
}
