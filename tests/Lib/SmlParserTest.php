<?php

namespace App\Tests\Lib;

use App\Lib\SmlParser;
use App\Tests\Api\ApiPowerTest;
use PHPUnit\Framework\TestCase;

class SmlParserTest extends TestCase
{
    public function testParsesMeterValues(): void
    {
        $record = (new SmlParser())->parse_sml_hexdata(ApiPowerTest::SML, 'CRC16_X_25');

        $values = [];
        foreach ($record['body']['vallist'] as $entry) {
            if (isset($entry['OBIS'])) {
                $values[$entry['OBIS']] = $entry;
            }
        }

        $this->assertSame(108905, $values['1-0:1.8.0*255']['value']);
        $this->assertEqualsWithDelta(0.1, $values['1-0:1.8.0*255']['scaler'], 1e-9);
        $this->assertSame('Wh', $values['1-0:1.8.0*255']['unit']);

        $this->assertSame(286, $values['1-0:16.7.0*255']['value']);
        $this->assertSame('W', $values['1-0:16.7.0*255']['unit']);
    }
}
