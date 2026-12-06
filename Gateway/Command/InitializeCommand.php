<?php
declare(strict_types=1);

namespace VexPay\Payment\Gateway\Command;

use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order;
use VexPay\Payment\Model\AttemptState;
use VexPay\Payment\Model\Reference;

/**
 * Order placement: the order waits in Pending payment while the buyer pays on VEX Pay's hosted
 * checkout. No money moves here, and the confirmation e-mail waits for the payment.
 */
class InitializeCommand implements CommandInterface
{
    /**
     * @param AttemptState $state
     * @param Reference $reference
     */
    public function __construct(
        private readonly AttemptState $state,
        private readonly Reference $reference
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(array $commandSubject)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $stateObject = $commandSubject['stateObject'];
        $payment = $paymentDO->getPayment();
        $order = $payment->getOrder();

        $order->setCanSendNewEmailFlag(false);
        $stateObject->setState(Order::STATE_PENDING_PAYMENT);
        $stateObject->setStatus(Order::STATE_PENDING_PAYMENT);
        $stateObject->setIsNotified(false);

        $attempt = $this->state->read($payment);
        $attempt['reference'] = $this->reference->build(
            (int) $order->getStore()->getWebsiteId(),
            (string) $order->getIncrementId()
        );
        $this->state->write($payment, $attempt);

        return null;
    }
}
