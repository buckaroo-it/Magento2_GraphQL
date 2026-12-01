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

namespace Buckaroo\Magento2Graphql\Plugin\PlaceOrder;

use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\QuoteGraphQl\Model\Resolver\PlaceOrder;

/**
 * Before a Buckaroo cart becomes an order through GraphQL: marks the payment as a GraphQL order and stores
 * the headless return URL (buckaroo_return_url of placeOrder, a URL from setBuckarooReturnUrl, or the
 * store default).
 */
class SetReturnUrl
{
    /**
     * @var GetCartForUser
     */
    private GetCartForUser $getCartForUser;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var ReturnUrl
     */
    private ReturnUrl $returnUrl;

    /**
     * @param GetCartForUser $getCartForUser
     * @param CartRepositoryInterface $cartRepository
     * @param ReturnUrl $returnUrl
     */
    public function __construct(
        GetCartForUser $getCartForUser,
        CartRepositoryInterface $cartRepository,
        ReturnUrl $returnUrl
    ) {
        $this->getCartForUser = $getCartForUser;
        $this->cartRepository = $cartRepository;
        $this->returnUrl = $returnUrl;
    }

    /**
     * Store the return URL on the cart payment
     *
     * @param PlaceOrder $subject
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return void
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeResolve(
        PlaceOrder $subject,
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ): void {
        $maskedCartId = $args['input']['cart_id'] ?? null;
        if (!is_string($maskedCartId) || $maskedCartId === '') {
            return;
        }

        $storeId = (int)$context->getExtensionAttributes()->getStore()->getId();
        $quote = $this->getCartForUser->execute($maskedCartId, $context->getUserId(), $storeId);
        $payment = $quote->getPayment();
        if (strpos((string)$payment->getMethod(), 'buckaroo_magento2_') !== 0) {
            return;
        }

        // Lasting marker for later requests about this order (admin capture/refund: static push URL)
        $payment->setAdditionalInformation(ReturnUrl::GRAPHQL_ORDER_KEY, true);

        // Explicit input wins; otherwise keep a URL set with setBuckarooReturnUrl, else use the store default
        $input = $args['input']['buckaroo_return_url'] ?? null;
        if ($input !== null || !$payment->getAdditionalInformation(ReturnUrl::PAYMENT_KEY)) {
            $url = $this->returnUrl->resolve($input, $storeId);
            if ($url !== null) {
                $payment->setAdditionalInformation(ReturnUrl::PAYMENT_KEY, $url);
            }
        }

        $this->cartRepository->save($quote);
    }
}
