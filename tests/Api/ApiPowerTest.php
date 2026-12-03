<?php

namespace App\Tests\Api;

class ApiPowerTest extends ApiTestCase
{
    /**
     * SML telegram with 1-0:1.8.0*255 = 108905 (scaler 10^-1) and 1-0:16.7.0*255 = 286 (scaler 10^0).
     */
    public const SML = '1b1b1b1b010101017609a5010000000d1d55620062007265000001017601010900000000000460c10b0a01495452000350217f72620165000460c2016328df007609a5010000000d1d566200620072650000070177010b0a01495452000350217f070100620affff72620165000460c275770701006032010101010101044954520177070100600100ff010101010b0a01495452000350217f0177070100010800ff65001c810401621e52ff69000000000001a9690177070100020800ff0101621e52ff6900000000000075920177070100100700ff0101621b5200550000011e0101016387bd007609a5010000000d1d576200620072650000020171016331170000001b1b1b1b1a024a68';

    public function testUpdate(): void
    {
        $this->post('/api/power/add', self::SML);

        $this->assertResponseStatusCodeSame(200);

        $daily = $this->db()->fetchAssociative('SELECT total, scaler FROM power_daily WHERE ts = CURDATE()');
        $this->assertEquals(108905, $daily['total']);
        $this->assertEquals(-1, $daily['scaler']);

        // a scaler exponent of 0 must be stored as 0 (regression: log10(0) = -INF on PHP 8.5)
        $hourly = $this->db()->fetchAssociative('SELECT value, scaler FROM power_hourly ORDER BY ts DESC LIMIT 1');
        $this->assertEquals(286, $hourly['value']);
        $this->assertEquals(0, $hourly['scaler']);
    }
}
