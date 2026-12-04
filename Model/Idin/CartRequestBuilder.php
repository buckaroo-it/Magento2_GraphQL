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

namespace Buckaroo\Magento2Graphql\Model\Idin;

use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Magento\Framework\UrlInterface;
use Magento\Quote\Model\Quote;

/**
 * Builds the iDIN verify request for a cart whose result is stored for that cart
 *
 * Buckaroo returns the shopper to buckaroo_graphql/idin/process with the id and nonce of the
 * verification as signed additional parameters (see CartVerification and ReturnProcessor).
 */
class CartRequestBuilder
{
    public const RETURN_ROUTE = 'buckaroo_graphql/idin/process';

    /**
     * @var ReturnUrl
     */
    private ReturnUrl $returnUrl;

    /**
     * @var CartVerification
     */
    private CartVerification $cartVerification;

    /**
     * @var UrlInterface
     */
    private UrlInterface $urlBuilder;

    /**
     * @param ReturnUrl $returnUrl
     * @param CartVerification $cartVerification
     * @param UrlInterface $urlBuilder
     */
    public function __construct(ReturnUrl $returnUrl, CartVerification $cartVerification, UrlInterface $urlBuilder)
    {
        $this->returnUrl = $returnUrl;
        $this->cartVerification = $cartVerification;
        $this->urlBuilder = $urlBuilder;
    }

    /**
     * Start a verification for the cart (and its customer) and build the request for it
     *
     * The caller must have checked that the cart belongs to the current user.
     *
     * @param Quote $quote
     * @param string $issuer
     * @param mixed $frontEndUrl
     * @param int $storeId
     *
     * @return array
     */
    public function build(Quote $quote, string $issuer, $frontEndUrl, int $storeId): array
    {
        $this->returnUrl->assertAllowed($frontEndUrl, $storeId);

        $customerId = $quote->getCustomerIsGuest() || !$quote->getCustomerId() ? null : (int)$quote->getCustomerId();
        $verification = $this->cartVerification->start((int)$quote->getId(), $customerId, (string)$frontEndUrl);
        $url = $this->urlBuilder->getUrl(self::RETURN_ROUTE, ['_scope' => $storeId, '_nosid' => true]);

        return [
            'payment_method' => 'idin',
            'returnURL' => $url,
            'returnURLError' => $url,
            'returnURLCancel' => $url,
            'returnURLReject' => $url,
            'issuer' => $issuer,
            'additionalParameters' => [
                'service_action_from_magento' => 'verify',
                'initiated_by_magento' => 1,
                'idin_request' => $verification['id'],
                'idin_nonce' => $verification['nonce'],
            ],
        ];
    }
}
