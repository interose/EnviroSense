<?php

namespace App\Tests\Command;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

class PurgeHourlyCommandTest extends KernelTestCase
{
    private Connection $db;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->db = static::getContainer()->get('doctrine')->getConnection();
        $this->tester = new CommandTester((new Application($kernel))->find('app:purge-hourly'));

        // ts is the primary key: avoid NOW(), other tests insert power readings at NOW() as well
        $this->db->executeStatement('DELETE FROM power_hourly');
        $this->db->executeStatement("INSERT INTO power_hourly (ts, value, scaler) VALUES (NOW() - INTERVAL 200 DAY, 1, 0), (NOW() - INTERVAL 100 DAY, 2, 0), (NOW() - INTERVAL 1 HOUR, 3, 0)");
    }

    protected function tearDown(): void
    {
        $this->db->executeStatement('DELETE FROM power_hourly');
        parent::tearDown();
    }

    public function testDryRunDeletesNothing(): void
    {
        $this->tester->execute(['--days' => 90, '--dry-run' => true]);

        $this->tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('power_hourly', $this->tester->getDisplay());
        $this->assertEquals(3, $this->db->fetchOne('SELECT COUNT(*) FROM power_hourly'));
    }

    public function testPurgesRowsOlderThanGivenDays(): void
    {
        $this->tester->execute(['--days' => 150]);

        $this->tester->assertCommandIsSuccessful();
        $this->assertEquals([2, 3], array_map('intval', $this->db->fetchFirstColumn('SELECT value FROM power_hourly ORDER BY ts')));
    }

    public function testPurgesOnlyTheGivenTable(): void
    {
        $this->db->executeStatement('DELETE FROM anker_hourly');
        $this->db->executeStatement('INSERT INTO anker_hourly (ts, solar_power, home_load, battery_charge_power, battery_discharge_power, grid_to_home, solar_to_grid, battery_soc, battery_energy) VALUES (NOW() - INTERVAL 40 DAY, 1, 0, 0, 0, 0, 0, 0, 0), (NOW() - INTERVAL 30 DAY, 2, 0, 0, 0, 0, 0, 0, 0)');

        try {
            $this->tester->execute(['--days' => 35, '--table' => ['anker_hourly']]);

            $this->tester->assertCommandIsSuccessful();
            $this->assertEquals([2], array_map('intval', $this->db->fetchFirstColumn('SELECT solar_power FROM anker_hourly')));
            $this->assertEquals(3, $this->db->fetchOne('SELECT COUNT(*) FROM power_hourly'));
            $this->assertStringNotContainsString('power_hourly', $this->tester->getDisplay());
        } finally {
            $this->db->executeStatement('DELETE FROM anker_hourly');
        }
    }

    public function testUnknownTableFails(): void
    {
        $this->tester->execute(['--days' => 35, '--table' => ['anker_hourli']]);

        $this->assertSame(1, $this->tester->getStatusCode());
        $this->assertStringContainsString('No hourly table matches: anker_hourli', $this->tester->getDisplay());
        $this->assertEquals(3, $this->db->fetchOne('SELECT COUNT(*) FROM power_hourly'));
    }

    public function testAllHourlyTablesAreRegistered(): void
    {
        $this->tester->execute(['--days' => 90, '--dry-run' => true]);
        $output = $this->tester->getDisplay();

        foreach (['anker_hourly', 'gas_hourly', 'photovoltaics_hourly', 'power_hourly', 'solar_hourly', 'sensor'] as $table) {
            $this->assertStringContainsString('Processing table: '.$table, $output);
        }
    }
}
