<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Sales\Model\Order;

/**
 * Finds VEX Pay orders and runs updates under the order's row lock.
 */
interface OrderLocatorInterface
{
    /**
     * A VEX Pay order of a website by increment id, without a lock (signature check, reads).
     *
     * @param int $websiteId
     * @param string $incrementId
     * @return Order|null
     */
    public function find(int $websiteId, string $incrementId): ?Order;

    /**
     * Runs $update with the order freshly loaded under `SELECT … FOR UPDATE`, in one transaction.
     *
     * So a webhook and the sweep can never both invoice.
     *
     * @param int $orderId
     * @param callable $update receives the locked Order
     * @return mixed what $update returned
     */
    public function withLock(int $orderId, callable $update);

    /**
     * VEX Pay orders still in Pending payment and untouched since $before, oldest first.
     *
     * @param \DateTimeInterface $before
     * @param int $limit
     * @return Order[]
     */
    public function findStale(\DateTimeInterface $before, int $limit): array;

    /**
     * Marks an order as just checked so the sweep doesn't re-read it on every run.
     *
     * @param int $orderId
     * @return void
     */
    public function touch(int $orderId): void;
}
