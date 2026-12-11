<?php
declare(strict_types=1);

namespace VexPay\Payment\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use VexPay\Payment\Model\Config;
use VexPay\Payment\Model\ReturnHandler;
use VexPay\Payment\Observer\RedirectToCheckout;

/**
 * GET /vexpay/checkout/return: the buyer is back from VEX Pay. Shows the order as it is after
 * one re-read; it never marks the order paid on its own.
 */
class ReturnAction implements HttpGetActionInterface
{
    /**
     * @param RequestInterface $request
     * @param CheckoutSession $checkoutSession
     * @param ReturnHandler $handler
     * @param RedirectFactory $redirectFactory
     * @param ManagerInterface $messages
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly CheckoutSession $checkoutSession,
        private readonly ReturnHandler $handler,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messages
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $order = $this->checkoutSession->getLastRealOrder();
        if (!$order || !$order->getId() || $order->getPayment() === null
            || $order->getPayment()->getMethod() !== Config::METHOD_CODE) {
            return $redirect->setPath('checkout/cart');
        }
        $this->checkoutSession->setData(RedirectToCheckout::RETURNED_FLAG, (string) $order->getId());
        $result = $this->handler->handle($order, (array) $this->request->getParams());

        if ($result['show'] === ReturnHandler::SHOW_CART) {
            $this->checkoutSession->restoreQuote();
            $this->messages->addNoticeMessage(
                (string) __('Your payment was not completed and the order was canceled. You can try again.')
            );

            return $redirect->setPath('checkout/cart');
        }
        if ($result['canceledByBuyer']) {
            // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
            $this->messages->addNoticeMessage((string) __(
                'Your order is waiting for payment. If you did not finish paying, it will be canceled when the payment page expires.'
            ));
            // phpcs:enable Generic.Files.LineLength.TooLong
        }

        return $redirect->setPath('checkout/onepage/success');
    }
}
