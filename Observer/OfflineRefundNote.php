<?php
declare(strict_types=1);

namespace VexPay\Payment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use VexPay\Payment\Model\Config;
use VexPay\Payment\Model\OrderActions;

/**
 * "Refund Offline" on a VEX Pay order moves no money: say so on the order, so it is never
 * mistaken for a refund VEX Pay made.
 */
class OfflineRefundNote implements ObserverInterface
{
    /**
     * @inheritDoc
     */
    public function execute(Observer $observer)
    {
        $creditmemo = $observer->getEvent()->getData('creditmemo');
        if ($creditmemo === null || $creditmemo->getData(OrderActions::EXTERNAL_REVERSAL_FLAG)) {
            return;
        }
        $order = $creditmemo->getOrder();
        $payment = $order ? $order->getPayment() : null;
        $offline = (bool) $creditmemo->getOfflineRequested() || !$creditmemo->getTransactionId();
        if ($payment === null || $payment->getMethod() !== Config::METHOD_CODE || !$offline) {
            return;
        }
        $order->addCommentToStatusHistory((string) __(
            'VEX Pay: credit memo refunded offline. VEX Pay did not move this money; return %1 to the buyer by hand.',
            $order->formatPriceTxt($creditmemo->getGrandTotal())
        ));
    }
}
