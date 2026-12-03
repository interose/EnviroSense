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

    public function testAllHourlyTablesAreRegistered(): void
    {
        $this->tester->execute(['--days' => 90, '--dry-run' => true]);
        $output = $this->tester->getDisplay();

        foreach (['anker_hourly', 'gas_hourly', 'photovoltaics_hourly', 'power_hourly', 'solar_hourly', 'sensor'] as $table) {
            $this->assertStringContainsString('Processing table: '.$table, $output);
        }
    }
}
