<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Sales\Model\Order;

/**
 * The buyer comes back from the hosted checkout. The query string is never trusted: the page
 * re-reads the payment from VEX Pay once and then shows the order as it is.
 */
class ReturnHandler
{
    public const SHOW_SUCCESS = 'success';

    public const SHOW_CART = 'cart';

    /**
     * @param Reconciler $reconciler
     * @param OrderLocatorInterface $locator
     */
    public function __construct(
        private readonly Reconciler $reconciler,
        private readonly OrderLocatorInterface $locator
    ) {
    }

    /**
     * Re-read the payment once and tell what the buyer should see.
     *
     * @param Order $order the checkout session's last order
     * @param array $query ignored on purpose, beyond whether the buyer canceled
     * @return array{show: string, canceledByBuyer: bool, state: string}
     */
    public function handle(Order $order, array $query): array
    {
        $this->reconciler->sync($order);
        $websiteId = (int) $order->getStore()->getWebsiteId();
        $current = $this->locator->find($websiteId, (string) $order->getIncrementId()) ?? $order;
        $state = (string) $current->getState();

        return [
            'show' => $state === Order::STATE_CANCELED ? self::SHOW_CART : self::SHOW_SUCCESS,
            'canceledByBuyer' => isset($query['canceled']) && $state === Order::STATE_PENDING_PAYMENT,
            'state' => $state,
        ];
    }
}
