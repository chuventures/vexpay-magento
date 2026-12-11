<?php
declare(strict_types=1);

namespace VexPay\Payment\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\UrlInterface;
use Psr\Log\LoggerInterface;
use VexPay\Payment\Model\CheckoutSessionStarter;

/**
 * GET /vexpay/checkout/redirect: sends the buyer of the last order to VEX Pay's hosted checkout.
 */
class Redirect implements HttpGetActionInterface
{
    /**
     * @param CheckoutSession $checkoutSession
     * @param CheckoutSessionStarter $starter
     * @param RedirectFactory $redirectFactory
     * @param UrlInterface $url
     * @param ManagerInterface $messages
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly CheckoutSessionStarter $starter,
        private readonly RedirectFactory $redirectFactory,
        private readonly UrlInterface $url,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $order = $this->checkoutSession->getLastRealOrder();
        if (!$order || !$order->getId()) {
            return $redirect->setPath('checkout/cart');
        }
        try {
            $target = $this->starter->start($order, $this->url->getUrl('vexpay/checkout/return', ['_secure' => true]));
        } catch (\Throwable $e) {
            $this->logger->error('VEX Pay: could not start the checkout: ' . $e->getMessage());
            $this->messages->addErrorMessage(
                (string) __('We could not open the VEX Pay payment page. Please try again in a moment.')
            );
            // Let the buyer see the order instead of looping back here.
            $this->checkoutSession->setData('vexpay_returned_order_id', (string) $order->getId());

            return $redirect->setPath('checkout/onepage/success');
        }

        return $redirect->setUrl($target);
    }
}
