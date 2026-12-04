<?php

declare(strict_types=1);

namespace Leat\LoyaltyAsync\Model\ResourceModel;

use Leat\AsyncQueue\Model\ResourceModel\Job\Grid\BlockExemptionInterface;
use Leat\LoyaltyAsync\Model\Queue\Type\Contact\ContactCreate;
use Leat\LoyaltyAsync\Model\Queue\Type\Contact\Order\CreateAndProcess;
use Magento\Framework\App\ResourceConnection;

/**
 * Lets a job run while the customer has an unsynced contact create request in another job: the job may be the
 * one that has to run first for that contact to exist.
 */
class ContactCreateExemption implements BlockExemptionInterface
{
    /**
     * The exemption is plain SQL over the queue tables, merged into the job validation query.
     *
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * EXISTS over the unsynced contact create requests of the same customer and source in another job. A giftcard order job
     * (contact create per giftcard, then create_and_process) does not count: it would let the customer's later jobs,
     * such as a return of that same order, run before the order is in Leat.
     *
     * @param string $jobAlias
     * @return string
     */
    public function getSql(string $jobAlias): string
    {
        $connection = $this->resource->getConnection();
        $orderRequests = $connection->select()
            ->from(['ce_o' => $this->resource->getTableName('async_queue_request')], [new \Zend_Db_Expr('1')])
            ->where('ce_o.job_id = ce_j.job_id')
            ->where('ce_o.type_code = ?', CreateAndProcess::getTypeCode());
        $select = $connection->select()
            ->from(['ce_r' => $this->resource->getTableName('async_queue_request')], [new \Zend_Db_Expr('1')])
            ->join(['ce_j' => $this->resource->getTableName('async_queue_job')], 'ce_r.job_id = ce_j.job_id', [])
            ->where('ce_j.relation_id = ' . $connection->quoteIdentifier($jobAlias . '.relation_id'))
            ->where('ce_j.source_id <=> ' . $connection->quoteIdentifier($jobAlias . '.source_id'))
            ->where('ce_r.type_code = ?', ContactCreate::getTypeCode())
            ->where('ce_r.is_synced = ?', 0)
            ->where('ce_j.job_id != ' . $connection->quoteIdentifier($jobAlias . '.job_id'))
            ->where('NOT EXISTS (' . $orderRequests . ')');

        return 'EXISTS (' . $select . ')';
    }
}
