<?php

declare(strict_types=1);

namespace App\Monitoring\Repository;

use App\Monitoring\Entity\Check;
use App\Monitoring\Entity\CheckResult;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CheckResult>
 */
class CheckResultRepository extends ServiceEntityRepository
{
    private const string DATETIME_FORMAT = 'Y-m-d H:i:s';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CheckResult::class);
    }

    /**
     * Native SQL because DQL knows neither date_bin nor percentile_cont.
     * Only buckets that have results come back; the caller fills the gaps.
     *
     * @return array<string, array{total: int, ok: int, timed: int, sumMs: int, p95Ms: ?float}> keyed by the bucket start, as 'Y-m-d H:i:s'
     */
    public function aggregate(Check $check, \DateTimeImmutable $from, \DateTimeImmutable $to, int $bucketSeconds): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT date_bin(CAST(:step AS integer) * interval '1 second', checked_at, CAST(:from AS timestamp)) AS bucket,
                   count(*)                                                                     AS total,
                   count(*) FILTER (WHERE success)                                              AS ok,
                   count(duration_ms) FILTER (WHERE success)                                    AS timed,
                   coalesce(sum(duration_ms) FILTER (WHERE success), 0)                         AS sum_ms,
                   percentile_cont(0.95) WITHIN GROUP (ORDER BY duration_ms) FILTER (WHERE success) AS p95_ms
            FROM check_results
            WHERE check_id = :check
              AND checked_at >= CAST(:from AS timestamp)
              AND checked_at < CAST(:to AS timestamp)
            GROUP BY bucket
            SQL, [
            'check' => $check->getId()->toRfc4122(),
            'from' => $from->format(self::DATETIME_FORMAT),
            'to' => $to->format(self::DATETIME_FORMAT),
            'step' => $bucketSeconds,
        ]);

        $buckets = [];
        foreach ($rows as $row) {
            $buckets[new \DateTimeImmutable($row['bucket'])->format(self::DATETIME_FORMAT)] = [
                'total' => (int) $row['total'],
                'ok' => (int) $row['ok'],
                'timed' => (int) $row['timed'],
                'sumMs' => (int) $row['sum_ms'],
                'p95Ms' => $row['p95_ms'] === null ? null : (float) $row['p95_ms'],
            ];
        }

        return $buckets;
    }
}
