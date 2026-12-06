<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Order lookups for VEX Pay through Magento's resource models and query builder (no raw SQL).
 */
class OrderLocator implements OrderLocatorInterface
{
    /**
     * @param CollectionFactory $collectionFactory
     * @param OrderRepositoryInterface $orderRepository
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @inheritDoc
     */
    public function find(int $websiteId, string $incrementId): ?Order
    {
        try {
            $storeIds = $this->storeManager->getWebsite($websiteId)->getStoreIds();
        } catch (\Exception $e) {
            return null;
        }
        if ($storeIds === []) {
            return null;
        }
        $collection = $this->collectionFactory->create()
            ->addFieldToFilter('increment_id', $incrementId)
            ->addFieldToFilter('store_id', ['in' => array_values($storeIds)])
            ->setPageSize(1);
        $order = $collection->getFirstItem();

        return $order->getId() ? $order : null;
    }

    /**
     * @inheritDoc
     */
    public function withLock(int $orderId, callable $update)
    {
        $connection = $this->resource->getConnection('sales');
        $connection->beginTransaction();
        try {
            $select = $connection->select()
                ->from($this->resource->getTableName('sales_order', 'sales'), ['entity_id'])
                ->where('entity_id = ?', $orderId)
                ->forUpdate(true);
            $connection->fetchOne($select);
            /** @var Order $order */
            $order = $this->orderRepository->get($orderId);
            $result = $update($order);
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * @inheritDoc
     */
    public function findStale(\DateTimeInterface $before, int $limit): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('main_table.state', Order::STATE_PENDING_PAYMENT)
            ->addFieldToFilter('main_table.updated_at', ['lt' => $before->format('Y-m-d H:i:s')]);
        $collection->getSelect()
            ->join(
                ['vexpay_payment' => $collection->getTable('sales_order_payment')],
                'vexpay_payment.parent_id = main_table.entity_id',
                []
            )
            ->where('vexpay_payment.method = ?', Config::METHOD_CODE)
            ->order('main_table.updated_at ASC')
            ->limit($limit);

        return array_values($collection->getItems());
    }

    /**
     * @inheritDoc
     */
    public function touch(int $orderId): void
    {
        $connection = $this->resource->getConnection('sales');
        $connection->update(
            $this->resource->getTableName('sales_order', 'sales'),
            ['updated_at' => gmdate('Y-m-d H:i:s')],
            ['entity_id = ?' => $orderId]
        );
    }
}
