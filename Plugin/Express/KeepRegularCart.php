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

namespace Buckaroo\Magento2Graphql\Plugin\Express;

use Buckaroo\Magento2Graphql\Model\Express\ExpressCart;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;

/**
 * Keep a customer's express cart out of the "active cart of the customer" lookup
 *
 * Magento takes the customer's newest active cart as their cart (customerCart, the Luma session).
 * An express cart is newer while the express payment runs, and stays active when the shopper
 * cancels it. The lookup then returns the customer's regular cart instead.
 */
class KeepRegularCart
{
    /**
     * @var ExpressCart
     */
    private ExpressCart $expressCart;

    /**
     * @param ExpressCart $expressCart
     */
    public function __construct(ExpressCart $expressCart)
    {
        $this->expressCart = $expressCart;
    }

    /**
     * Load the regular cart when the lookup found an express cart
     *
     * @param QuoteResource $subject
     * @param QuoteResource $result
     * @param Quote $quote
     * @param int|string $customerId
     *
     * @return QuoteResource
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterLoadByCustomerId(QuoteResource $subject, $result, $quote, $customerId)
    {
        $quoteId = (int)$quote->getId();
        if ($quoteId === 0 || !$this->expressCart->isExpressCart($quoteId)) {
            return $result;
        }

        $sharedStoreIds = $quote->getData('shared_store_ids');
        $row = $this->expressCart->findRegularCart((int)$customerId, (array)$quote->getSharedStoreIds());
        $quote->unsetData();
        if ($row !== null) {
            $quote->setData($row);
        }
        if ($sharedStoreIds !== null) {
            $quote->setData('shared_store_ids', $sharedStoreIds);
        }
        $quote->setOrigData();

        return $result;
    }
}
