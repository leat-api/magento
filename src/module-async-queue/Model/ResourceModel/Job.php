<?php

declare(strict_types=1);

namespace Leat\AsyncQueue\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Job extends AbstractDb
{
    public const TABLE_NAME = 'async_queue_job';

    /**
     * @inheritDoc
     */
    // phpcs:ignore
    protected function _construct()
    {
        $this->_init(self::TABLE_NAME, 'job_id');
    }

    /**
     * A job waits on the earlier open jobs of its customer, but only within its own source: separate sources
     * (connectors) sync independently, so one source's stuck job must not hold back another's.
     *
     * @param int $jobId
     * @param string $relationId
     * @param string|null $sourceId
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function hasOpenEarlierJob(int $jobId, string $relationId, ?string $sourceId): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'job_id')
            ->where('relation_id = ?', $relationId)
            // Jobs without a source still wait on each other. Not `<=> ?`: Zend quotes null as ''.
            ->where($sourceId === null ? 'source_id IS NULL' : $connection->quoteInto('source_id = ?', $sourceId))
            ->where('completed = ?', 0)
            ->where('job_id < ?', $jobId)
            ->limit(1);

        return (bool) $connection->fetchOne($select);
    }
}
