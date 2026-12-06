<?php
declare(strict_types=1);

namespace VexPay\Payment\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * The currencies VEX Pay's checkout takes an amount in.
 */
class Currency implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    public function toOptionArray()
    {
        return [
            ['value' => 'USD', 'label' => __('US dollar (USD)')],
            ['value' => 'VES', 'label' => __('Bolívar (VES)')],
        ];
    }
}
