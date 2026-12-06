<?php
declare(strict_types=1);

namespace VexPay\Payment\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Test or live keys.
 */
class Mode implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    public function toOptionArray()
    {
        return [
            ['value' => 'test', 'label' => __('Test')],
            ['value' => 'live', 'label' => __('Live')],
        ];
    }
}
