<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use VexPay\Payment\Core\Contract;

/**
 * Checkout reference of a Magento order: `mg_<website id>-<increment id>`.
 *
 * The website id (not its code) is used because the contract's attempt ids can't hold "_",
 * which Magento allows in website codes. Built and parsed by the shared core: at most 64
 * characters, never truncated.
 */
class Reference
{
    public const PREFIX = 'mg_';

    /**
     * The VEX Pay reference of an order.
     *
     * @param int $websiteId
     * @param string $incrementId
     * @return string
     * @throws \DomainException when the reference can't be built (too long, bad characters)
     */
    public function build(int $websiteId, string $incrementId): string
    {
        $result = Contract::buildReference(self::PREFIX, $websiteId . '-' . $incrementId);
        if (isset($result['error'])) {
            throw new \DomainException(sprintf(
                'Order %s can not be paid with VEX Pay: its reference is invalid (%s).',
                $incrementId,
                $result['error']
            ));
        }

        return $result['reference'];
    }

    /**
     * Website id and increment id of one of our references, or null when it isn't ours.
     *
     * @param string|null $reference
     * @return array{websiteId: int, incrementId: string}|null
     */
    public function parse(?string $reference): ?array
    {
        $parsed = Contract::parseReference($reference, [self::PREFIX]);
        if ($parsed === null || preg_match('/^(\d+)-(.+)$/', $parsed['attemptId'], $m) !== 1) {
            return null;
        }

        return ['websiteId' => (int) $m[1], 'incrementId' => $m[2]];
    }
}
