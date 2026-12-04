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

namespace Buckaroo\Magento2Graphql\Plugin\Idin;

use Buckaroo\Magento2\Model\ConfigProvider\Idin;
use Buckaroo\Magento2Graphql\Model\Idin\CartVerification;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Quote\Model\Quote;

/**
 * Counts an iDIN verification stored for the cart (verifyBuckarooIdin with cart_id) as verified
 *
 * The plugin's status reads the customer attribute or the Magento session. This adds the result
 * stored for the cart, for the same customer only (no customer for a guest cart). It applies
 * wherever the plugin asks for the status, including the check before an order is placed.
 */
class CartVerificationStatus
{
    /**
     * @var CartVerification
     */
    private CartVerification $cartVerification;

    /**
     * @param CartVerification $cartVerification
     */
    public function __construct(CartVerification $cartVerification)
    {
        $this->cartVerification = $cartVerification;
    }

    /**
     * Mark the status verified when the cart was verified for this customer
     *
     * @param Idin $subject
     * @param array $result
     * @param Quote $quote
     * @param CustomerInterface|null $customer
     *
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetIdinStatus(Idin $subject, array $result, Quote $quote, ?CustomerInterface $customer = null)
    {
        if (empty($result['active']) || !empty($result['verified']) || !$quote->getId()) {
            return $result;
        }

        $customerId = $customer !== null && $customer->getId() ? (int)$customer->getId() : null;
        if (!$this->cartVerification->isVerified((int)$quote->getId(), $customerId)) {
            return $result;
        }

        return ['active' => false, 'verified' => true];
    }
}
