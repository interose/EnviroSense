<?php

namespace App\Repository\Anker;

use App\Entity\Anker\Hourly;
use App\Repository\HourlyDataRepositoryInterface;
use App\Repository\HourlyDataRepositoryTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Hourly>
 */
class HourlyRepository extends ServiceEntityRepository implements HourlyDataRepositoryInterface
{
    use HourlyDataRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Hourly::class);
    }

    /**
     * The newest reading, or null when the table is empty.
     *
     * @throws Exception
     */
    public function getLatest(): ?array
    {
        $sql = 'SELECT * FROM anker_hourly ORDER BY ts DESC LIMIT 1';

        return $this->getEntityManager()->getConnection()->fetchAssociative($sql) ?: null;
    }

    /**
     * @throws Exception
     */
    public function getLastHours(int $hours = 24): array
    {
        $sql = <<<SQL
SELECT UNIX_TIMESTAMP(ts) AS timestamp, solar_power, home_load, battery_soc
FROM anker_hourly
WHERE ts > DATE_SUB(NOW(), INTERVAL :hours HOUR)
ORDER BY ts ASC
SQL;

        return $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, ['hours' => $hours]);
    }
}
