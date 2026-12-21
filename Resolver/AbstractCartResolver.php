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

namespace Buckaroo\Magento2Graphql\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;

/**
 * Base of the resolvers that work on a cart given by its masked id
 */
abstract class AbstractCartResolver implements ResolverInterface
{
    /**
     * @var GetCartForUser
     */
    protected $getCartForUser;

    /**
     * @var ErrorMapper
     */
    protected $errorMapper;

    /**
     * @param GetCartForUser $getCartForUser
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        GetCartForUser $getCartForUser,
        ErrorMapper $errorMapper
    ) {
        $this->getCartForUser = $getCartForUser;
        $this->errorMapper = $errorMapper;
    }

    /**
     * Check that a cart id was sent; the resolvers call this before their own work
     *
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return array
     * @throws \Magento\Framework\Exception\LocalizedException
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        if (empty($args['cart_id']) && empty($args['input']['cart_id'])) {
            throw $this->errorMapper->create(
                ErrorCode::VALIDATION,
                __('Required parameter "cart_id" is missing')
            );
        }

        return [];
    }

    /**
     * The caller's cart, checked by Magento for owner and store
     *
     * @param string $maskedQuoteId
     * @param ContextInterface $context
     * @return \Magento\Quote\Model\Quote
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    protected function getQuote(string $maskedQuoteId, ContextInterface $context)
    {
        // Shopping Cart validation: owner and store; not found and not allowed keep Magento's messages
        try {
            return $this->getCartForUser->execute(
                $maskedQuoteId,
                $context->getUserId(),
                (int)$context->getExtensionAttributes()->getStore()->getId()
            );
        } catch (\Throwable $throwable) {
            throw $this->errorMapper->fromThrowable($throwable, __METHOD__);
        }
    }
}
