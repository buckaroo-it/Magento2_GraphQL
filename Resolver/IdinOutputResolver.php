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

use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Idin\CartRequestBuilder;
use Buckaroo\Transaction\Response\TransactionResponse;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Payment\Gateway\Http\ClientInterface;
use Magento\Payment\Gateway\Http\TransferFactoryInterface;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;

/**
 * Starts an iDIN age verification and returns the redirect url of the issuer.
 *
 * With cart_id and return_url the verification belongs to that cart (and its customer): Buckaroo
 * returns the shopper to this module's buckaroo_graphql/idin/process, which stores the result for the
 * cart and sends the shopper on to return_url. No Magento session is needed, so this works for
 * front ends that authenticate with a bearer token and for guest carts.
 *
 * Without cart_id the plugin's session flow is used (request builder IdinVerifyRequest, wired in
 * etc/di.xml): the result is kept in the Magento session, so the front end has to share the Magento
 * session cookie.
 */
class IdinOutputResolver implements ResolverInterface
{
    /**
     * @var BuilderInterface
     */
    private BuilderInterface $requestDataBuilder;

    /**
     * @var TransferFactoryInterface
     */
    private TransferFactoryInterface $transferFactory;

    /**
     * @var ClientInterface
     */
    private ClientInterface $client;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @var GetCartForUser
     */
    private GetCartForUser $getCartForUser;

    /**
     * @var CartRequestBuilder
     */
    private CartRequestBuilder $cartRequestBuilder;

    /**
     * @param BuilderInterface $requestDataBuilder
     * @param TransferFactoryInterface $transferFactory
     * @param ClientInterface $client
     * @param ErrorMapper $errorMapper
     * @param GetCartForUser $getCartForUser
     * @param CartRequestBuilder $cartRequestBuilder
     */
    public function __construct(
        BuilderInterface $requestDataBuilder,
        TransferFactoryInterface $transferFactory,
        ClientInterface $client,
        ErrorMapper $errorMapper,
        GetCartForUser $getCartForUser,
        CartRequestBuilder $cartRequestBuilder
    ) {
        $this->requestDataBuilder = $requestDataBuilder;
        $this->transferFactory = $transferFactory;
        $this->client = $client;
        $this->errorMapper = $errorMapper;
        $this->getCartForUser = $getCartForUser;
        $this->cartRequestBuilder = $cartRequestBuilder;
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $input = $args['input'] ?? [];
        if (empty($input['issuer']) || !is_string($input['issuer'])) {
            throw $this->errorMapper->create(ErrorCode::VALIDATION, __('Parameter `%1` is required', 'issuer'));
        }

        $request = empty($input['cart_id']) ? null : $this->buildCartRequest($input, $context);

        try {
            $response = $this->send($request ?? $this->requestDataBuilder->build(['issuer' => $input['issuer']]));
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
        }

        $requiredAction = $response !== null ? $response->get('RequiredAction') : null;
        if (!empty($requiredAction['RedirectURL'])) {
            return ['redirect' => (string)$requiredAction['RedirectURL']];
        }

        throw $this->errorMapper->create(ErrorCode::UNKNOWN, __('Unfortunately iDIN not verified!'));
    }

    /**
     * Build an iDIN request whose result is stored for the cart
     *
     * @param array $input
     * @param ContextInterface $context
     *
     * @return array
     */
    private function buildCartRequest(array $input, ContextInterface $context): array
    {
        if (empty($input['return_url'])) {
            throw $this->errorMapper->create(
                ErrorCode::VALIDATION,
                __('Parameter `%1` is required', 'return_url')
            );
        }

        // Owner and store of the cart: a guest cart for guests, the customer's own cart for customers
        $storeId = (int)$context->getExtensionAttributes()->getStore()->getId();
        try {
            /** @var Quote $quote */
            $quote = $this->getCartForUser->execute((string)$input['cart_id'], $context->getUserId(), $storeId);

            return $this->cartRequestBuilder->build($quote, $input['issuer'], $input['return_url'], $storeId);
        } catch (\Throwable $throwable) {
            throw $this->errorMapper->fromThrowable($throwable, __METHOD__);
        }
    }

    /**
     * Send the iDIN verify request
     *
     * @param array $request
     *
     * @return TransactionResponse|null
     */
    private function send(array $request): ?TransactionResponse
    {
        $result = $this->client->placeRequest($this->transferFactory->create($request));
        $response = $result['object'] ?? null;

        return $response instanceof TransactionResponse ? $response : null;
    }
}
