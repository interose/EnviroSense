<?php

namespace App\Repository\Anker;

use App\Entity\Anker\Daily;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Daily>
 */
class DailyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Daily::class);
    }

    /**
     * Where the energy of the house came from, in kWh.
     * solar_to_home and battery_to_home only exist since 2026-04-21, so the sources are derived from the
     * older columns: home_usage = solar + battery_discharge + grid_to_home.
     */
    private const string HOME_SOURCES = <<<SQL
ROUND(SUM(GREATEST(home_usage - battery_discharge - grid_to_home, 0)) / 100, 1) AS from_solar,
ROUND(SUM(battery_discharge) / 100, 1) AS from_battery,
ROUND(SUM(grid_to_home) / 100, 1) AS from_grid
SQL;

    /**
     * Today's values in kWh (percentages as they are), or null before the first reading of the day.
     *
     * @throws Exception
     */
    public function getToday(): ?array
    {
        $sql = <<<SQL
SELECT solar_production / 100 AS solar_production, home_usage / 100 AS home_usage,
       solar_to_home / 100 AS solar_to_home, (battery_charge - grid_to_battery) / 100 AS solar_to_battery,
       solar_to_grid / 100 AS solar_to_grid, battery_to_home / 100 AS battery_to_home,
       grid_to_home / 100 AS grid_to_home, grid_to_battery / 100 AS grid_to_battery
FROM anker_daily
WHERE date = CURDATE()
SQL;

        return $this->getEntityManager()->getConnection()->fetchAssociative($sql) ?: null;
    }

    /**
     * @throws Exception
     */
    public function getLastDays(int $days = 7): array
    {
        $sources = self::HOME_SOURCES;
        $sql = <<<SQL
SELECT DATE_FORMAT(date, '%a') AS name, {$sources}, ROUND(SUM(solar_production) / 100, 1) AS solar
FROM anker_daily
WHERE date > DATE_SUB(CURDATE(), INTERVAL :days DAY)
GROUP BY date
ORDER BY date ASC
SQL;

        return $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, ['days' => $days]);
    }

    /**
     * The current month and the months before it.
     *
     * @throws Exception
     */
    public function getLastMonths(int $months = 12): array
    {
        $sources = self::HOME_SOURCES;
        $sql = <<<SQL
SELECT DATE_FORMAT(MIN(date), '%b') AS name, {$sources}, ROUND(SUM(solar_production) / 100) AS solar
FROM anker_daily
WHERE date >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL :months MONTH)
GROUP BY DATE_FORMAT(date, '%Y-%m')
ORDER BY DATE_FORMAT(date, '%Y-%m') ASC
SQL;

        return $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, ['months' => $months - 1]);
    }

    /**
     * @throws Exception
     */
    public function getYears(): array
    {
        $sources = self::HOME_SOURCES;
        $sql = <<<SQL
SELECT YEAR(date) AS name, {$sources}, ROUND(SUM(solar_production) / 100) AS solar
FROM anker_daily
GROUP BY YEAR(date)
ORDER BY YEAR(date) ASC
SQL;

        return $this->getEntityManager()->getConnection()->fetchAllAssociative($sql);
    }
}
