<?php

namespace App\Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;
/**
 * One happy path and the main error paths per ingestion endpoint.
 * The power endpoint is covered by ApiPowerTest.
 */
class ApiIngestionTest extends ApiTestCase
{
    public function testGas(): void
    {
        // each request is one impulse of the gas meter and adds 1 to the last known total
        $this->db()->executeStatement('DELETE FROM gas_daily');
        $this->db()->executeStatement('INSERT INTO gas_daily (ts, value, total) VALUES (CURDATE() - INTERVAL 1 DAY, 5, 1000)');

        $this->post('/api/gas/add', '');
        $this->post('/api/gas/add', '');

        $this->assertResponseIsSuccessful();
        $today = $this->db()->fetchAssociative('SELECT value, total FROM gas_daily WHERE ts = CURDATE()');
        $this->assertEquals(2, $today['value']);
        $this->assertEquals(1002, $today['total']);
        $this->assertGreaterThan(0, $this->db()->fetchOne('SELECT COUNT(*) FROM gas_hourly'));
    }

    public function testGasWithoutPreviousTotalIsRejected(): void
    {
        $this->db()->executeStatement('DELETE FROM gas_daily');

        $this->post('/api/gas/add', '');

        $this->assertResponseStatusCodeSame(400);
    }

    public function testPhotovoltaics(): void
    {
        $this->postJson('/api/pv/add', ['switch:0' => ['apower' => 12.34, 'aenergy' => ['total' => 5678.9]]]);

        $this->assertResponseIsSuccessful();
        $this->assertEquals(1234, $this->db()->fetchOne('SELECT value FROM photovoltaics_hourly ORDER BY ts DESC LIMIT 1'));
        $this->assertEquals(5679, $this->db()->fetchOne('SELECT total FROM photovoltaics_daily WHERE ts = CURDATE()'));
    }

    public function testSolar(): void
    {
        // today's total is yesterday's total plus today's yield
        $this->db()->executeStatement('DELETE FROM solar_daily');
        $this->db()->executeStatement('INSERT INTO solar_daily (ts, value, total) VALUES (CURDATE() - INTERVAL 1 DAY, 100, 10000)');

        $this->postJson('/api/solar/add', ['yield' => 4321]);

        $this->assertResponseIsSuccessful();
        $today = $this->db()->fetchAssociative('SELECT value, total FROM solar_daily WHERE ts = CURDATE()');
        $this->assertEquals(4321, $today['value']);
        $this->assertEquals(14321, $today['total']);
    }

    public function testSolarRejectsMoreThanOneValue(): void
    {
        $this->postJson('/api/solar/add', ['a' => 1, 'b' => 2]);

        $this->assertResponseStatusCodeSame(400);
    }

    public function testSensor(): void
    {
        // not one of the battery sensors in app.battery_sensors
        $mac = 'AA:BB:CC:DD:EE:01';
        $this->postJson('/api/sensor/add', ['m' => $mac, 't' => 21.5, 'h' => 45]);

        $this->assertResponseIsSuccessful();
        $payload = $this->db()->fetchOne('SELECT payload FROM sensor WHERE mac = ? ORDER BY ts DESC LIMIT 1', [$mac]);
        $this->assertSame(['t' => 21.5, 'h' => 45], json_decode($payload, true));
    }

    public function testSensorRequiresMac(): void
    {
        $this->postJson('/api/sensor/add', ['t' => 21.5]);

        $this->assertResponseStatusCodeSame(400);
    }

    public function testHeater(): void
    {
        $this->postJson('/api/heater/add', ['test_flow_temp' => 42.5, 'test_pump_on' => true]);

        $this->assertResponseIsSuccessful();
        $rows = $this->db()->fetchAllKeyValue("SELECT name, value FROM heating_system WHERE name LIKE 'test\\_%'");
        $this->assertEquals(['test_flow_temp' => '42.5', 'test_pump_on' => '1'], $rows);
    }

    #[DataProvider('invalidHeaterPayloads')]
    public function testHeaterRejectsInvalidPayload(string $body): void
    {
        $this->post('/api/heater/add', $body);

        $this->assertResponseStatusCodeSame(400);
    }

    public static function invalidHeaterPayloads(): iterable
    {
        yield 'list instead of object' => ['[1, 2, 3]'];
        yield 'empty object' => ['{}'];
        yield 'nested value' => ['{"a": {"b": 1}}'];
        yield 'name too long' => [json_encode([str_repeat('x', 101) => 1])];
    }

    #[DataProvider('jsonEndpoints')]
    public function testInvalidJsonIsRejected(string $uri): void
    {
        $this->post($uri, 'this is not json');

        $this->assertResponseStatusCodeSame(400);
    }

    public static function jsonEndpoints(): iterable
    {
        yield ['/api/pv/add'];
        yield ['/api/solar/add'];
        yield ['/api/sensor/add'];
        yield ['/api/heater/add'];
        yield ['/api/power/add'];
    }
}
