<?php

 namespace App\Lib;

 class AnkerDailyDto
 {
     public function __construct(
         public \DateTimeImmutable $ts,
         public int $batteryDischarge,
         public int $homeUsage,
         public int $gridToHome,
         public int $solarProduction,
         public int $batteryCharge,
         public int $solarToGrid,
         public int $batteryPercentage,
         public int $solarPercentage,
         public int $solarToHome = 0,
         public int $batteryToHome = 0,
         public int $gridToBattery = 0,
     )
     {
     }

     public static function fromJson(string $json): self
     {
         $content = json_decode($json, true);

         $obj = new self(
             new \DateTimeImmutable($content['date']),
             self::toHundredths($content['battery_discharge'] ?? 0),
             self::toHundredths($content['home_usage'] ?? 0),
             self::toHundredths($content['grid_to_home'] ?? 0),
             self::toHundredths($content['solar_production'] ?? 0),
             self::toHundredths($content['battery_charge'] ?? 0),
             self::toHundredths($content['solar_to_grid'] ?? 0),
             self::toHundredths($content['battery_percentage'] ?? 0),
             self::toHundredths($content['solar_percentage'] ?? 0),
             self::toHundredths($content['solar_to_home'] ?? 0),
             self::toHundredths($content['battery_to_home'] ?? 0),
             self::toHundredths($content['grid_to_battery'] ?? 0),
         );

         return $obj;
     }

     public static function fromCsv(array $line): self
     {
         $obj = new self(
             \DateTimeImmutable::createFromFormat('Y-m-d', $line[0]),
             self::toHundredths($line[1] ?? 0),
             self::toHundredths($line[2] ?? 0),
             self::toHundredths($line[3] ?? 0),
             self::toHundredths($line[5] ?? 0),
             self::toHundredths($line[6] ?? 0),
             self::toHundredths($line[7] ?? 0),
             self::toHundredths($line[8] ?? 0),
             self::toHundredths($line[9] ?? 0),
         );

         return $obj;
     }

     /**
      * Values are stored as integers in hundredths. Round instead of truncating,
      * because e.g. 0.29 * 100 is 28.999999999999996 as a float.
      */
     private static function toHundredths(mixed $value): int
     {
         return (int) round(floatval($value) * 100);
     }
 }