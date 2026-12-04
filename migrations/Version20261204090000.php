<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The old anker_hourly (one Solarbank) was never filled, so it is replaced without moving data.
 */
final class Version20261204090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rebuild anker_hourly for the whole PV system (3 Solarbank 2 Pro, combiner box, smart meter)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM anker_hourly') > 0,
            'anker_hourly is not empty: rebuilding it would delete its rows.',
        );

        $this->addSql('DROP TABLE anker_hourly');
        $this->addSql('CREATE TABLE anker_hourly (ts DATETIME NOT NULL, solar_power INT NOT NULL, home_load INT NOT NULL, battery_charge_power INT NOT NULL, battery_discharge_power INT NOT NULL, grid_to_home INT NOT NULL, solar_to_grid INT NOT NULL, battery_soc INT NOT NULL, battery_energy INT NOT NULL, PRIMARY KEY (ts)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE anker_hourly');
        $this->addSql('CREATE TABLE anker_hourly (ts DATETIME NOT NULL, power_unit VARCHAR(10) NOT NULL, solar_power1 INT NOT NULL, solar_power2 INT NOT NULL, solar_power3 INT NOT NULL, solar_power4 INT NOT NULL, battery_soc INT NOT NULL, battery_energy INT NOT NULL, charging_power INT NOT NULL, PRIMARY KEY (ts)) DEFAULT CHARACTER SET utf8mb4');
    }
}
