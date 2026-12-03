<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add solar_to_home, battery_to_home and grid_to_battery to anker_daily';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE anker_daily ADD solar_to_home INT DEFAULT 0 NOT NULL, ADD battery_to_home INT DEFAULT 0 NOT NULL, ADD grid_to_battery INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE anker_daily DROP solar_to_home, DROP battery_to_home, DROP grid_to_battery');
    }
}
