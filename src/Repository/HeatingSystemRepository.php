<?php

namespace App\Repository;

use App\Entity\HeatingSystem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<HeatingSystem>
 *
 * @method HeatingSystem|null find($id, $lockMode = null, $lockVersion = null)
 * @method HeatingSystem|null findOneBy(array $criteria, array $orderBy = null)
 * @method HeatingSystem[]    findAll()
 * @method HeatingSystem[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class HeatingSystemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HeatingSystem::class);
    }

    /**
     * @throws Exception
     */
    public function getLatestValueByProperty(string $property)
    {
        $conn = $this->getEntityManager()->getConnection();
        $sql = 'SELECT value FROM heating_system WHERE name = :property ORDER BY ts DESC LIMIT 1';
        $resultSet = $conn->executeQuery($sql, ['property' => $property]);

        $result = $resultSet->fetchFirstColumn();

        return $result[0] ?? 0;
    }

    /**
     * @throws Exception
     */
    public function insert(string $name, string $value): void
    {
        $this->insertMany([$name => $value]);
    }

    /**
     * Inserts several name/value pairs in a single statement, so all rows share the same timestamp.
     *
     * @param array<string, string> $values
     *
     * @throws Exception
     */
    public function insertMany(array $values): void
    {
        if ([] === $values) {
            return;
        }

        $placeholders = [];
        $params = [];
        foreach ($values as $name => $value) {
            $placeholders[] = '(?, ?, NOW())';
            $params[] = (string) $name;
            $params[] = (string) $value;
        }

        $sql = 'INSERT INTO heating_system (name, value, ts) VALUES '.implode(', ', $placeholders);

        $this->getEntityManager()->getConnection()->executeStatement($sql, $params);
    }
}
