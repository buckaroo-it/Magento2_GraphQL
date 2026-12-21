<?php

/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the MIT License
 * It is available through the world-wide-web at this URL:
 * https://tldrlegal.com/license/mit-license
 * If you are unable to obtain it through the world-wide-web, please send an email
 * to support@buckaroo.nl so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this module to newer
 * versions in the future. If you wish to customize this module for your
 * needs please contact support@buckaroo.nl for more information.
 *
 * @copyright Copyright (c) Buckaroo B.V.
 * @license   https://tldrlegal.com/license/mit-license
 */

namespace Buckaroo\Magento2Graphql\Resolver\Giftcard;

use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentMethods;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

/**
 * Name of a giftcard or voucher payment on the cart
 *
 * Giftcards carry the label of the Buckaroo giftcard list; other partial payments (vouchers) have no
 * such row and use the plugin's label for the service code, as buckarooProcessVoucherTransaction does.
 */
class Name extends Base implements ResolverInterface
{
    /**
     * @var PartialPaymentMethods
     */
    private PartialPaymentMethods $partialPaymentMethods;

    /**
     * @param PartialPaymentMethods $partialPaymentMethods
     */
    public function __construct(PartialPaymentMethods $partialPaymentMethods)
    {
        $this->partialPaymentMethods = $partialPaymentMethods;
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $name = $this->getField('label', $value);
        if ($name !== null && $name !== '') {
            return $name;
        }

        $serviceCode = (string)$this->getField('servicecode', $value);

        return $this->partialPaymentMethods->getLabel($serviceCode) ?? $serviceCode;
    }
}
