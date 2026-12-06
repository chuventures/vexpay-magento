<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use GuzzleHttp\Client as GuzzleClient;
use Magento\Framework\App\ProductMetadataInterface;
use Psr\Http\Client\ClientInterface;
use VexPay\Payment\Core\Client as CoreClient;
use VexPay\Payment\Model\Http\ClientHeaderTransport;
use VexPay\VexPayClient;

/**
 * Builds a vexpay/vexpay-php client for one website's key, identifying the module to VEX Pay.
 */
class ClientFactory
{
    public const CLIENT_NAME = 'vexpay-magento';

    private const TIMEOUT_SECONDS = 30;

    /**
     * @var ClientInterface|null
     */
    private ?ClientInterface $transport = null;

    /**
     * @param Config $config
     * @param ProductMetadataInterface $productMetadata
     */
    public function __construct(
        private readonly Config $config,
        private readonly ProductMetadataInterface $productMetadata
    ) {
    }

    /**
     * A copy of this factory that sends through $transport (tests).
     *
     * @param ClientInterface $transport
     * @return self
     */
    public function withTransport(ClientInterface $transport): self
    {
        $copy = clone $this;
        $copy->transport = $transport;

        return $copy;
    }

    /**
     * Client for a website's configured key.
     *
     * @param int|null $websiteId
     * @return VexPayClient
     * @throws \DomainException when the website has no key
     */
    public function forWebsite(?int $websiteId): VexPayClient
    {
        $key = $this->config->getApiKey($websiteId);
        if ($key === null) {
            throw new \DomainException('VEX Pay has no API key for this website.');
        }

        return $this->create($key, $this->config->getApiBaseUrl($websiteId));
    }

    /**
     * Client for a given key (e.g. one being validated before it is saved).
     *
     * @param string $apiKey
     * @param string $baseUrl
     * @return VexPayClient
     */
    public function create(string $apiKey, string $baseUrl = Config::DEFAULT_API_BASE_URL): VexPayClient
    {
        $inner = $this->transport ?? new GuzzleClient([
            'timeout' => self::TIMEOUT_SECONDS,
            'connect_timeout' => 10,
        ]);

        return new VexPayClient([
            'api_key' => $apiKey,
            'base_url' => $baseUrl,
            'max_network_retries' => 2,
            'http_client' => new ClientHeaderTransport($inner, $this->clientHeader()),
        ]);
    }

    /**
     * VexPay-Client: {"sdk":"vexpay-magento","sdkVersion":…,"runtime":"php",…,"app":{"name":"magento",…}}.
     *
     * Built by the shared core, which validates every part of it.
     *
     * @return string
     */
    public function clientHeader(): string
    {
        $platform = ['name' => 'magento'];
        $version = (string) $this->productMetadata->getVersion();
        if (preg_match('/^[0-9A-Za-z.+-]{1,32}$/', $version) === 1) {
            $platform['version'] = $version;
        }
        // The core client only builds the header here; it never sends anything.
        return (new CoreClient('unused', self::CLIENT_NAME, Version::VERSION, $platform))->clientHeader();
    }
}
