<?php

declare(strict_types=1);

namespace Leat\LoyaltyAsync\Model\ResourceModel;

use Leat\LoyaltyAsync\Model\Queue\Type\Contact\ContactCreate;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

class JobQueries
{
    protected AdapterInterface $connection;

    public function __construct(
        protected ResourceConnection $resource
    ) {
        $this->connection = $this->resource->getConnection();
    }

    /**
     * Check if the customer does not already have a pending creation request
     *
     * @param $customerId
     * @return bool
     */
    public function hasCreateJob($customerId): bool
    {
        $select = $this->connection->select()->from(
            ['pir' => $this->connection->getTableName('async_queue_request')],
            'pir.request_id'
        )->joinInner(
            ['pij' => $this->connection->getTableName('async_queue_job')],
            'pir.job_id = pij.job_id'
        )->where(
            'pij.relation_id = ?',
            $customerId
        )->where(
            'pir.is_synced = ?',
            false
        )->where(
            'type_code = ?',
            ContactCreate::getTypeCode()
        );

        return !empty($this->connection->fetchAll($select));
    }
}
