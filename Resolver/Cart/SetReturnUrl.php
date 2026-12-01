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

namespace Buckaroo\Magento2Graphql\Resolver\Cart;

use Buckaroo\Magento2\Logging\Log;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Buckaroo\Magento2Graphql\Resolver\AbstractCartResolver;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Buckaroo\Magento2Graphql\Helper\GraphqlDetector;
use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Magento\Quote\Api\CartRepositoryInterface;

class SetReturnUrl extends AbstractCartResolver
{

    public const ADDITIONAL_RETURN_URL = ReturnUrl::PAYMENT_KEY;
    /**
     * @var GetCartForUser
     */
    protected $getCartForUser;

    /**
     * @var Log
     */
    private $logger;

    /**
     * @var GraphqlDetector
     */
    private $graphqlDetector;

    /**
     * @var ReturnUrl
     */
    private ReturnUrl $returnUrl;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @param GetCartForUser $getCartForUser
     * @param Log $logger
     * @param GraphqlDetector $graphqlDetector
     * @param ReturnUrl $returnUrl
     * @param CartRepositoryInterface $cartRepository
     */
    public function __construct(
        GetCartForUser $getCartForUser,
        Log $logger,
        GraphqlDetector $graphqlDetector,
        ReturnUrl $returnUrl,
        CartRepositoryInterface $cartRepository
    ) {
        parent::__construct($getCartForUser);
        $this->logger = $logger;
        $this->graphqlDetector = $graphqlDetector;
        $this->returnUrl = $returnUrl;
        $this->cartRepository = $cartRepository;
    }

    /**
     * Store the return URL on the cart payment (deprecated; send buckaroo_return_url with placeOrder)
     *
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return array
     * @throws GraphQlInputException
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        // Mark this as a GraphQL context for push URL detection
        $this->graphqlDetector->markAsGraphqlContext();

        parent::resolve($field, $context, $info, $value, $args);

        if (empty($args['input']['return_url'])) {
            throw new GraphQlInputException(
                __('Required parameter "return_url" is missing')
            );
        }

        $returnUrl = $args['input']['return_url'];
        $cartId = $args['input']['cart_id'];
        $storeId = (int)$context->getExtensionAttributes()->getStore()->getId();
        $this->returnUrl->assertAllowed($returnUrl, $storeId);

        try {
            $quote = $this->getQuote($cartId, $context);
            $quote->getPayment()->setAdditionalInformation(
                self::ADDITIONAL_RETURN_URL,
                $this->withCartId($returnUrl, $cartId)
            );
            $this->cartRepository->save($quote);
        } catch (\Throwable $th) {
            $this->logger->addDebug((string)$th);
            throw new GraphQlInputException(
                __('Unknown buckaroo error occurred')
            );
        }

        return [
            "success" => true
        ];
    }

    /**
     * Append the masked cart id as 1.x did, but only to a plain path URL
     *
     * A URL with a query, a fragment or placeholders is stored as given, so the cart id does not end up
     * inside a query value such as the payment token.
     *
     * @param string $returnUrl
     * @param string $cartId
     * @return string
     */
    private function withCartId(string $returnUrl, string $cartId): string
    {
        if (strpbrk($returnUrl, '?#{') !== false) {
            return $returnUrl;
        }

        return rtrim($returnUrl, '/') . '/' . rawurlencode($cartId);
    }
}
