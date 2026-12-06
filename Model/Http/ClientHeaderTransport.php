<?php
declare(strict_types=1);

namespace VexPay\Payment\Model\Http;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * PSR-18 transport for vexpay/vexpay-php that names the module in VexPay-Client.
 *
 * The SDK would report itself as `vexpay-php` with the module as its app; the store-plugin
 * contract wants the plugin as `sdk` and the platform as `app`, so the header is replaced with the
 * one the shared core builds. Everything else (retries, idempotency keys) stays the SDK's.
 */
class ClientHeaderTransport implements ClientInterface
{
    /**
     * @param ClientInterface $inner
     * @param string $clientHeader
     */
    public function __construct(
        private readonly ClientInterface $inner,
        private readonly string $clientHeader
    ) {
    }

    /**
     * @inheritDoc
     */
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return $this->inner->sendRequest($request->withHeader('VexPay-Client', $this->clientHeader));
    }
}
