<?php
declare(strict_types=1);

namespace VexPay\Payment\Controller\Webhook;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use VexPay\Payment\Model\WebhookHandler;

/**
 * POST /vexpay/webhook. CSRF is off for this route only: VEX Pay can't send a form key, and every
 * delivery is checked against the website's signing secret instead.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @param HttpRequest $request
     * @param JsonFactory $jsonFactory
     * @param WebhookHandler $handler
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly JsonFactory $jsonFactory,
        private readonly WebhookHandler $handler
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $signature = $this->request->getHeader('VexPay-Signature');
        $result = $this->handler->handle(
            (string) $this->request->getContent(),
            is_string($signature) ? $signature : null
        );

        return $this->jsonFactory->create()->setHttpResponseCode($result['http'])->setData($result['body']);
    }

    /**
     * @inheritDoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
