<?php

namespace App\Entity\Photovoltaics;

use App\Repository\Photovoltaics\HourlyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: HourlyRepository::class), ORM\Table(name: 'photovoltaics_hourly')]
class Hourly
{
    #[ORM\Id]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $ts = null;

    #[ORM\Column]
    private ?int $value = null;

    public function getTs(): ?\DateTimeImmutable
    {
        return $this->ts;
    }

    public function getValue(): ?int
    {
        return $this->value;
    }

    public function setValue(int $value): self
    {
        $this->value = $value;

        return $this;
    }
}
