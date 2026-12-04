<?php

declare(strict_types=1);

namespace Leat\LoyaltyAsync\Model\ResourceModel;

use Leat\AsyncQueue\Model\ResourceModel\Job\Grid\BlockExemptionInterface;
use Leat\AsyncQueue\Service\JobDigest;
use Leat\LoyaltyAsync\Model\Queue\Type\Contact\Order\CreateAndProcess;
use Magento\Framework\App\ResourceConnection;

/**
 * Lets a job run while the earlier open jobs of the customer only wait on an admin because their order request
 * ran out of retries (e.g. rejected by Leat): a failed order does not depend on the customer's later jobs.
 */
class RejectedOrderExemption implements BlockExemptionInterface
{
    /**
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * NOT EXISTS over the earlier open jobs of the same customer and source that are not just a failed order: such a job still
     * holds the waiting job back. True when there is no earlier open job at all.
     *
     * @inheritDoc
     */
    public function getSql(string $jobAlias): string
    {
        $connection = $this->resource->getConnection();

        // An order request that ran out of retries and was not synced.
        $exhaustedOrder = $connection->select()
            ->from(['ro_r' => $this->resource->getTableName('async_queue_request')], [new \Zend_Db_Expr('1')])
            ->where('ro_r.job_id = ro_j.job_id')
            ->where('ro_r.type_code = ?', CreateAndProcess::getTypeCode())
            ->where('ro_r.is_synced = ?', 0)
            ->where('ro_r.attempt >= ?', JobDigest::MAX_ATTEMPTS);

        // An earlier open job of the same customer and source that has no such request.
        $blockingJob = $connection->select()
            ->from(['ro_j' => $this->resource->getTableName('async_queue_job')], [new \Zend_Db_Expr('1')])
            ->where('ro_j.relation_id = ' . $connection->quoteIdentifier($jobAlias . '.relation_id'))
            ->where('ro_j.source_id <=> ' . $connection->quoteIdentifier($jobAlias . '.source_id'))
            ->where('ro_j.completed = ?', 0)
            ->where('ro_j.job_id < ' . $connection->quoteIdentifier($jobAlias . '.job_id'))
            ->where('NOT EXISTS (' . $exhaustedOrder . ')');

        return 'NOT EXISTS (' . $blockingJob . ')';
    }
}
