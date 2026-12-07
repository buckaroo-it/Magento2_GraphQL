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

namespace Buckaroo\Magento2Graphql\Resolver\Token;

use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Token\TokenGuard;
use Buckaroo\Magento2Graphql\Model\Token\TokenProvider;
use Buckaroo\Magento2Graphql\Resolver\AbstractCartResolver;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;

/**
 * Click to Pay token for a cart
 */
class ClickToPayToken extends AbstractCartResolver
{
    public const CLICKTOPAY = 'buckaroo_magento2_clicktopay';

    /**
     * @var TokenGuard
     */
    private TokenGuard $tokenGuard;

    /**
     * @var TokenProvider
     */
    private TokenProvider $tokenProvider;

    /**
     * @param GetCartForUser $getCartForUser
     * @param ErrorMapper $errorMapper
     * @param TokenGuard $tokenGuard
     * @param TokenProvider $tokenProvider
     */
    public function __construct(
        GetCartForUser $getCartForUser,
        ErrorMapper $errorMapper,
        TokenGuard $tokenGuard,
        TokenProvider $tokenProvider
    ) {
        parent::__construct($getCartForUser, $errorMapper);
        $this->tokenGuard = $tokenGuard;
        $this->tokenProvider = $tokenProvider;
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        parent::resolve($field, $context, $info, $value, $args);

        /** @var Quote $quote */
        $quote = $this->getQuote((string)$args['cart_id'], $context);
        try {
            $this->tokenGuard->assertAvailable($quote, self::CLICKTOPAY);
            $this->tokenGuard->consume('clicktopay', $quote);

            return $this->tokenProvider->clickToPay((int)$quote->getStoreId());
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
        }
    }
}
