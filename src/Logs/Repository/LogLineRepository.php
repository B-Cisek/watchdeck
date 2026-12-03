<?php

declare(strict_types=1);

namespace App\Logs\Repository;

use App\Logs\Controller\Query\LogLinesQuery;
use App\Logs\Entity\LogLine;
use App\Logs\Entity\LogSource;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LogLine>
 */
class LogLineRepository extends ServiceEntityRepository
{
    /** 6 parameters per row, well under PostgreSQL's limit of 65535 per statement. */
    private const int ROWS_PER_INSERT = 1000;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LogLine::class);
    }

    /**
     * Plain SQL because the ORM would throw on a duplicate event_hash and close the entity manager.
     *
     * @param list<array{log_source_id: string, docker_id: string, logged_at: string, stream: string, message: string, event_hash: string}> $rows
     *
     * @return array<string, int> ids of the rows inserted, by event_hash; duplicates are left out
     */
    public function insertIgnoringDuplicates(array $rows): array
    {
        $connection = $this->getEntityManager()->getConnection();
        $inserted = [];

        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            $values = implode(', ', array_fill(0, \count($chunk), '(?, ?, ?, ?, ?, ?)'));
            $result = $connection->executeQuery(
                "INSERT INTO log_lines (log_source_id, docker_id, logged_at, stream, message, event_hash)
                 VALUES {$values}
                 ON CONFLICT (event_hash) DO NOTHING
                 RETURNING event_hash, id",
                array_merge(...array_map(array_values(...), $chunk)),
            );

            foreach ($result->fetchAllKeyValue() as $hash => $id) {
                $inserted[(string) $hash] = (int) $id;
            }
        }

        return $inserted;
    }

    /**
     * The newest lines of one source, oldest first. With "before", the lines older than that one,
     * ordered like the list itself: by loggedAt, then id, as batches may arrive out of order.
     *
     * @return list<LogLine> empty when "before" is not a line of this source
     */
    public function findLatestOfSource(LogSource $logSource, LogLinesQuery $query): array
    {
        $qb = $this->createQueryBuilder('l')
            ->andWhere('l.logSource = :source')
            ->setParameter('source', $logSource->getId(), 'uuid')
            ->orderBy('l.loggedAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($query->limit)
        ;

        if ($query->before !== null) {
            $before = $this->findOneBy(['id' => $query->before, 'logSource' => $logSource]);
            if ($before === null) {
                return [];
            }

            $qb
                ->andWhere('l.loggedAt < :at OR (l.loggedAt = :at AND l.id < :id)')
                // Not Types::DATETIME_IMMUTABLE: it would format without microseconds and miss the cursor's own second.
                ->setParameter('at', $before->getLoggedAt()->format('Y-m-d H:i:s.u'))
                ->setParameter('id', $query->before)
            ;
        }

        /** @var list<LogLine> $lines */
        $lines = $qb->getQuery()->getResult();

        return array_reverse($lines);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<LogLine> by loggedAt, then id: the order they were logged in
     */
    public function findByIdsInLogOrder(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values($this->createQueryBuilder('l')
            ->andWhere('l.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('l.loggedAt', 'ASC')
            ->addOrderBy('l.id', 'ASC')
            ->getQuery()
            ->getResult());
    }
}
