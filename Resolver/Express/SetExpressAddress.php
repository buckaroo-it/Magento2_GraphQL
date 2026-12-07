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

declare(strict_types=1);

namespace Buckaroo\Magento2Graphql\Resolver\Express;

use Buckaroo\Magento2\Model\ConfigProvider\Method\Ideal;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Paypal;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Express\ExpressAddress;
use Buckaroo\Magento2Graphql\Model\Express\ExpressConfig;
use Buckaroo\Magento2Graphql\Resolver\AbstractCartResolver;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;

/**
 * Set the address the shopper shared so far on a PayPal Express or iDEAL Fast Checkout cart
 */
class SetExpressAddress extends AbstractCartResolver
{
    private const METHODS = [Paypal::CODE, Ideal::CODE];

    /**
     * @var ExpressConfig
     */
    private ExpressConfig $expressConfig;

    /**
     * @var ExpressAddress
     */
    private ExpressAddress $expressAddress;

    /**
     * @param GetCartForUser $getCartForUser
     * @param ErrorMapper $errorMapper
     * @param ExpressConfig $expressConfig
     * @param ExpressAddress $expressAddress
     */
    public function __construct(
        GetCartForUser $getCartForUser,
        ErrorMapper $errorMapper,
        ExpressConfig $expressConfig,
        ExpressAddress $expressAddress
    ) {
        parent::__construct($getCartForUser, $errorMapper);
        $this->expressConfig = $expressConfig;
        $this->expressAddress = $expressAddress;
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        parent::resolve($field, $context, $info, $value, $args);
        $input = $args['input'] ?? [];
        $method = (string)($input['payment_method'] ?? '');
        if (!in_array($method, self::METHODS, true)) {
            throw $this->errorMapper->create(
                ErrorCode::VALIDATION,
                __('The express address is only used for %1 and %2.', Paypal::CODE, Ideal::CODE)
            );
        }

        /** @var Quote $quote */
        $quote = $this->getQuote((string)$input['cart_id'], $context);
        if (!$this->expressConfig->isEnabled($method, $quote->getStoreId()) || (int)$quote->getItemsCount() === 0) {
            throw $this->errorMapper->create(
                ErrorCode::METHOD_UNAVAILABLE,
                __('This express payment is not available for this cart.')
            );
        }

        try {
            return ['cart' => ['model' => $this->expressAddress->apply($quote, $method, $input['address'] ?? [])]];
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
        }
    }
}
