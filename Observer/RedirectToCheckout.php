<?php
declare(strict_types=1);

namespace VexPay\Payment\Observer;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use VexPay\Payment\Model\Config;

/**
 * Every checkout (Luma, Hyvä, others) lands on checkout/onepage/success after placing an order.
 * For a VEX Pay order not yet paid, send the buyer to the hosted checkout first. That is why the
 * module needs no checkout JavaScript. The return page marks the order so this happens once.
 */
class RedirectToCheckout implements ObserverInterface
{
    public const RETURNED_FLAG = 'vexpay_returned_order_id';

    /**
     * @param CheckoutSession $checkoutSession
     * @param ActionFlag $actionFlag
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly ActionFlag $actionFlag,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(Observer $observer)
    {
        $order = $this->checkoutSession->getLastRealOrder();
        if (!$order || !$order->getId() || $order->getPayment() === null
            || $order->getPayment()->getMethod() !== Config::METHOD_CODE
            || $order->getState() !== Order::STATE_PENDING_PAYMENT
            || (string) $this->checkoutSession->getData(self::RETURNED_FLAG) === (string) $order->getId()) {
            return;
        }
        $controller = $observer->getEvent()->getData('controller_action');
        $this->actionFlag->set('', ActionInterface::FLAG_NO_DISPATCH, true);
        $controller->getResponse()->setRedirect($this->url->getUrl('vexpay/checkout/redirect'));
    }
}
