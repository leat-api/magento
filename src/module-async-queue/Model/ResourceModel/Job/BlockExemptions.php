<?php

declare(strict_types=1);

namespace Leat\AsyncQueue\Model\ResourceModel\Job;

use Leat\AsyncQueue\Api\Data\JobInterface;
use Leat\AsyncQueue\Model\ResourceModel\Job\Grid\BlockExemptionInterface;
use Magento\Framework\App\ResourceConnection;

/**
 * The single list of reasons a job runs although earlier jobs of the same customer and source are still open.
 * Other modules add their exemptions through di.xml. The queue (JobDigest::validateJob) and the admin job grid
 * both use this list, so what the cron lets through and what the grid calls "blocked" cannot drift apart.
 */
class BlockExemptions
{
    /**
     * @param ResourceConnection $resource
     * @param BlockExemptionInterface[] $exemptions
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly array $exemptions = []
    ) {
    }

    /**
     * SQL condition, true when any exemption applies to the job.
     *
     * @param string $jobAlias alias of the job table, columns job_id and relation_id
     * @return string|null null when there are no exemptions
     */
    public function getSql(string $jobAlias): ?string
    {
        $sql = array_map(fn(BlockExemptionInterface $e) => $e->getSql($jobAlias), array_values($this->exemptions));

        return $sql ? '(' . implode(' OR ', $sql) . ')' : null;
    }

    /**
     * Whether the queue lets this job run although earlier jobs of the customer are open.
     *
     * @param JobInterface $job
     * @return bool
     */
    public function isExempt(JobInterface $job): bool
    {
        $sql = $this->getSql('w');
        if ($job->getRelationId() === null || $sql === null) {
            return false;
        }

        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['w' => $this->resource->getTableName('async_queue_job')], 'job_id')
            ->where('w.job_id = ?', $job->getJobId())
            ->where($sql);

        return (bool) $connection->fetchOne($select);
    }
}
