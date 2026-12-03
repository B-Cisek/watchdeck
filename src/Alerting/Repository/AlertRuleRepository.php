<?php

declare(strict_types=1);

namespace App\Alerting\Repository;

use App\Alerting\Entity\AlertRule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<AlertRule>
 */
class AlertRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AlertRule::class);
    }

    /**
     * Oldest first, with their channels. A filter left out does not narrow the list.
     *
     * @return list<AlertRule>
     */
    public function findFiltered(?Uuid $serviceId, ?Uuid $checkId): array
    {
        $query = $this->createQueryBuilder('r')
            ->addSelect('ch')
            ->leftJoin('r.channels', 'ch')
            ->orderBy('r.createdAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
        ;

        if ($serviceId !== null) {
            $query->andWhere('r.service = :service')->setParameter('service', $serviceId, UuidType::NAME);
        }

        if ($checkId !== null) {
            $query->andWhere('r.check = :check')->setParameter('check', $checkId, UuidType::NAME);
        }

        return array_values($query->getQuery()->getResult());
    }

    /**
     * The enabled rules watching the check, with their check, service and channels.
     *
     * @return list<AlertRule>
     */
    public function findEnabledForCheck(Uuid $checkId): array
    {
        return array_values($this->createQueryBuilder('r')
            ->addSelect('c', 's', 'ch')
            ->join('r.check', 'c')
            ->join('c.service', 's')
            ->leftJoin('r.channels', 'ch')
            ->andWhere('r.check = :check')
            ->andWhere('r.enabled = true')
            ->setParameter('check', $checkId, UuidType::NAME)
            ->orderBy('r.createdAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult());
    }

    /**
     * The enabled log rules watching the source: its own, and those of every container of its
     * service. Locked until the transaction ends, so two batches of one source never count over
     * each other. Without joins: PostgreSQL does not lock the nullable side of an outer join.
     *
     * @return list<AlertRule>
     */
    public function findEnabledForLogSourceLocked(Uuid $logSourceId, Uuid $serviceId): array
    {
        return array_values($this->createQueryBuilder('r')
            ->andWhere('r.enabled = true')
            ->andWhere('r.check IS NULL')
            ->andWhere('r.logSource = :source OR (r.logSource IS NULL AND r.service = :service)')
            ->setParameter('source', $logSourceId, UuidType::NAME)
            ->setParameter('service', $serviceId, UuidType::NAME)
            ->orderBy('r.createdAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult());
    }
}
