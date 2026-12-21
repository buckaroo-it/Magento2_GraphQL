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

namespace Buckaroo\Magento2Graphql\Helper;

use Magento\Framework\App\RequestInterface;
use Buckaroo\Magento2Graphql\Model\ReturnUrl;

/**
 * Tells whether a payment belongs to a GraphQL request or a GraphQL order
 *
 * Detection only reads the current request and the order itself, never shared state, so it stays
 * right when the GraphQL Application Server handles many requests in one process.
 */
class GraphqlDetector
{
    /**
     * @var RequestInterface
     */
    protected $request;

    /**
     * @param RequestInterface $request
     */
    public function __construct(RequestInterface $request)
    {
        $this->request = $request;
    }

    /**
     * Check if the current request is a GraphQL request
     *
     * @param mixed $transactionBuilder Order (plugin 2.x) or transaction builder (1.x)
     * @return bool
     */
    public function isGraphqlRequest($transactionBuilder = null)
    {
        // Method 1: Check if we're in a GraphQL context via request path
        if ($this->isGraphqlEndpoint()) {
            return true;
        }

        // Method 2: Check for GraphQL-specific markers in payment data
        if ($this->hasGraphqlPaymentMarkers($transactionBuilder)) {
            return true;
        }

        return false;
    }

    /**
     * Check if current request is to GraphQL endpoint
     *
     * @return bool
     */
    protected function isGraphqlEndpoint()
    {
        $requestUri = $this->request->getRequestUri();
        $pathInfo = $this->request->getPathInfo();

        // Check for GraphQL endpoints
        return (
            strpos($pathInfo, '/graphql') !== false ||
            strpos($requestUri, '/graphql') !== false ||
            $this->request->getHeader('Content-Type') === 'application/json' &&
            $this->request->getModuleName() === 'graphql'
        );
    }

    /**
     * Check for GraphQL-specific markers in payment data
     *
     * @param mixed $transactionBuilder
     * @return bool
     */
    protected function hasGraphqlPaymentMarkers($transactionBuilder = null)
    {
        if (!$transactionBuilder) {
            return false;
        }

        try {
            // Plugin 2.x passes the order itself; 1.x passed a transaction builder holding it
            $order = $transactionBuilder instanceof \Magento\Sales\Model\Order
                ? $transactionBuilder
                : (method_exists($transactionBuilder, 'getOrder') ? $transactionBuilder->getOrder() : null);
            if ($order) {
                if ($order->getPayment()) {
                    $additionalInfo = $order->getPayment()->getAdditionalInformation();

                    if ($this->isMarkedAsGraphqlOrder((array)$additionalInfo)) {
                        return true;
                    }
                }
            }
        } catch (\Exception $e) {
            // If any error occurs, assume it's not GraphQL
            return false;
        }

        return false;
    }

    /**
     * Whether the payment carries a GraphQL marker
     *
     * Marked by placeOrder (2.0.0), by a headless return URL, by the return URL key of module 1.x on
     * older orders, or by the payment origin set by the GraphQL data provider.
     *
     * @param array $additionalInfo
     * @return bool
     */
    private function isMarkedAsGraphqlOrder(array $additionalInfo): bool
    {
        return !empty($additionalInfo[ReturnUrl::GRAPHQL_ORDER_KEY])
            || isset($additionalInfo[ReturnUrl::PAYMENT_KEY])
            || isset($additionalInfo[ReturnUrl::LEGACY_PAYMENT_KEY])
            || ($additionalInfo['buckaroo_payment_from'] ?? null) === 'graphQl';
    }
}
