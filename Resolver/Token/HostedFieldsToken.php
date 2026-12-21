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

use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Token\TokenGuard;
use Buckaroo\Magento2Graphql\Model\Token\TokenProvider;
use Buckaroo\Magento2Graphql\Resolver\AbstractCartResolver;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;

/**
 * Hosted Fields token for the card form of a cart (cards, or Bancontact with Hosted Fields)
 */
class HostedFieldsToken extends AbstractCartResolver
{
    public const CREDITCARDS = 'buckaroo_magento2_creditcards';
    public const MRCASH = 'buckaroo_magento2_mrcash';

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
        $method = $args['payment_method'] ?? self::CREDITCARDS;
        if (!in_array($method, [self::CREDITCARDS, self::MRCASH], true)) {
            throw $this->errorMapper->create(
                ErrorCode::VALIDATION,
                __('Hosted Fields tokens are only issued for %1 and %2.', self::CREDITCARDS, self::MRCASH)
            );
        }

        /** @var Quote $quote */
        $quote = $this->getQuote((string)$args['cart_id'], $context);
        try {
            $this->tokenGuard->assertAvailable($quote, $method);
            $this->tokenGuard->consume($method === self::MRCASH ? 'hostedfields_bancontact' : 'hostedfields', $quote);

            return $this->tokenProvider->hostedFields($method, (int)$quote->getStoreId());
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
        }
    }
}
