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

namespace Buckaroo\Magento2Graphql\Model;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Service\Sales\Quote\Recreate;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use Magento\Sales\Model\Order;

/**
 * Gives the shopper the cart of a failed order back, without a checkout session
 *
 * The Luma return page does this through the checkout session. A headless client calls the status
 * mutation with a bearer token or no cookies at all, so the cart is found through the order instead
 * and handed back as a masked cart id the client can use in the cart mutations.
 */
class CartRestorer
{
    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var Recreate
     */
    private Recreate $recreate;

    /**
     * @var QuoteIdToMaskedQuoteIdInterface
     */
    private QuoteIdToMaskedQuoteIdInterface $quoteIdToMaskedQuoteId;

    /**
     * @var QuoteIdMaskFactory
     */
    private QuoteIdMaskFactory $quoteIdMaskFactory;

    /**
     * @var QuoteIdMaskResource
     */
    private QuoteIdMaskResource $quoteIdMaskResource;

    /**
     * @var Log
     */
    private Log $logger;

    /**
     * @param CartRepositoryInterface $cartRepository
     * @param Recreate $recreate
     * @param QuoteIdToMaskedQuoteIdInterface $quoteIdToMaskedQuoteId
     * @param QuoteIdMaskFactory $quoteIdMaskFactory
     * @param QuoteIdMaskResource $quoteIdMaskResource
     * @param Log $logger
     */
    public function __construct(
        CartRepositoryInterface $cartRepository,
        Recreate $recreate,
        QuoteIdToMaskedQuoteIdInterface $quoteIdToMaskedQuoteId,
        QuoteIdMaskFactory $quoteIdMaskFactory,
        QuoteIdMaskResource $quoteIdMaskResource,
        Log $logger
    ) {
        $this->cartRepository = $cartRepository;
        $this->recreate = $recreate;
        $this->quoteIdToMaskedQuoteId = $quoteIdToMaskedQuoteId;
        $this->quoteIdMaskFactory = $quoteIdMaskFactory;
        $this->quoteIdMaskResource = $quoteIdMaskResource;
        $this->logger = $logger;
    }

    /**
     * Make the order's cart active again and return its masked id, or null when it cannot be given back
     *
     * The cart is only reopened while it still belongs to this order: once it was placed again it carries
     * another reserved order id, and a customer who already filled another cart keeps that one.
     *
     * @param Order $order
     * @return string|null
     */
    public function restore(Order $order): ?string
    {
        try {
            $quote = $this->getOrderQuote($order);
            if ($quote === null) {
                return null;
            }

            if (!$quote->getIsActive()) {
                if (!$this->canReopen($quote, $order)) {
                    return null;
                }
                $this->recreate->recreate($quote);
                $quote->collectTotals();
                $this->cartRepository->save($quote);
            }

            return $this->getMaskedId((int)$quote->getId());
        } catch (\Throwable $th) {
            $this->logger->addError(sprintf(
                '%s|order %s|cart not restored: %s',
                __METHOD__,
                $order->getIncrementId(),
                $th->getMessage()
            ));
            return null;
        }
    }

    /**
     * The quote the order was placed from, if it still exists, has items and has the order's owner
     *
     * @param Order $order
     * @return Quote|null
     */
    private function getOrderQuote(Order $order): ?Quote
    {
        try {
            $quote = $this->cartRepository->get((int)$order->getQuoteId());
        } catch (NoSuchEntityException $e) {
            return null;
        }

        if (!$quote instanceof Quote
            || !$quote->getItemsCount()
            || (int)$quote->getCustomerId() !== (int)$order->getCustomerId()
        ) {
            return null;
        }

        return $quote;
    }

    /**
     * Whether an inactive quote may be made active again for this order
     *
     * @param Quote $quote
     * @param Order $order
     * @return bool
     */
    private function canReopen(Quote $quote, Order $order): bool
    {
        if ((string)$quote->getReservedOrderId() !== (string)$order->getIncrementId()) {
            return false;
        }

        $customerId = (int)$order->getCustomerId();
        if ($customerId === 0) {
            return true;
        }

        try {
            $activeQuote = $this->cartRepository->getActiveForCustomer($customerId);
        } catch (NoSuchEntityException $e) {
            return true;
        }

        if ((int)$activeQuote->getId() === (int)$quote->getId()) {
            return true;
        }

        // Front ends often ask customerCart right after placeOrder, which opens an empty cart; that one gives way
        if ($activeQuote->getItemsCount()) {
            return false;
        }
        $activeQuote->setIsActive(false);
        $this->cartRepository->save($activeQuote);

        return true;
    }

    /**
     * Masked id of the quote; customer carts made outside GraphQL may not have one yet
     *
     * @param int $quoteId
     * @return string
     */
    private function getMaskedId(int $quoteId): string
    {
        $maskedId = $this->quoteIdToMaskedQuoteId->execute($quoteId);
        if ($maskedId !== '') {
            return $maskedId;
        }

        $quoteIdMask = $this->quoteIdMaskFactory->create();
        $quoteIdMask->setQuoteId($quoteId);
        $this->quoteIdMaskResource->save($quoteIdMask);

        return (string)$quoteIdMask->getMaskedId();
    }
}
