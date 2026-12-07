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

namespace Buckaroo\Magento2Graphql\Model\Express;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\GuestCartManagementInterface;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;

/**
 * Separate carts for express payments from a product page
 *
 * A guest gets a normal new guest cart. A customer gets a second active cart that only this module
 * knows about: it is marked as an express cart, so it never replaces the customer's regular cart
 * (see Plugin\Express\KeepRegularCart). A new express cart closes the customer's earlier open ones.
 */
class ExpressCart
{
    public const TABLE = 'buckaroo_graphql_express_cart';

    /**
     * @var GuestCartManagementInterface
     */
    private GuestCartManagementInterface $guestCartManagement;

    /**
     * @var QuoteFactory
     */
    private QuoteFactory $quoteFactory;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var CustomerRepositoryInterface
     */
    private CustomerRepositoryInterface $customerRepository;

    /**
     * @var QuoteIdMaskFactory
     */
    private QuoteIdMaskFactory $quoteIdMaskFactory;

    /**
     * @var QuoteIdMaskResource
     */
    private QuoteIdMaskResource $quoteIdMaskResource;

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @param GuestCartManagementInterface $guestCartManagement
     * @param QuoteFactory $quoteFactory
     * @param CartRepositoryInterface $cartRepository
     * @param CustomerRepositoryInterface $customerRepository
     * @param QuoteIdMaskFactory $quoteIdMaskFactory
     * @param QuoteIdMaskResource $quoteIdMaskResource
     * @param ResourceConnection $resource
     */
    public function __construct(
        GuestCartManagementInterface $guestCartManagement,
        QuoteFactory $quoteFactory,
        CartRepositoryInterface $cartRepository,
        CustomerRepositoryInterface $customerRepository,
        QuoteIdMaskFactory $quoteIdMaskFactory,
        QuoteIdMaskResource $quoteIdMaskResource,
        ResourceConnection $resource
    ) {
        $this->guestCartManagement = $guestCartManagement;
        $this->quoteFactory = $quoteFactory;
        $this->cartRepository = $cartRepository;
        $this->customerRepository = $customerRepository;
        $this->quoteIdMaskFactory = $quoteIdMaskFactory;
        $this->quoteIdMaskResource = $quoteIdMaskResource;
        $this->resource = $resource;
    }

    /**
     * Create an empty express cart and return its masked id
     *
     * @param int|null $customerId Null or 0 for a guest
     * @param int $storeId
     *
     * @return string
     */
    public function create(?int $customerId, int $storeId): string
    {
        if (!$customerId) {
            return (string)$this->guestCartManagement->createEmptyCart();
        }

        $quote = $this->quoteFactory->create();
        $quote->setStoreId($storeId);
        $quote->assignCustomer($this->customerRepository->getById($customerId));
        // Inactive until it is marked, so the customer's cart lookup never sees it unmarked
        $quote->setIsActive(false);
        $this->cartRepository->save($quote);

        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), [
            'quote_id' => (int)$quote->getId(),
            'customer_id' => $customerId,
        ]);
        $quote->setIsActive(true);
        $this->cartRepository->save($quote);
        $this->closeEarlierCarts($customerId);

        $mask = $this->quoteIdMaskFactory->create();
        $mask->setQuoteId((int)$quote->getId());
        $this->quoteIdMaskResource->save($mask);

        return (string)$mask->getMaskedId();
    }

    /**
     * Whether the cart is a customer's express cart
     *
     * @param int $quoteId
     *
     * @return bool
     */
    public function isExpressCart(int $quoteId): bool
    {
        $connection = $this->resource->getConnection();

        return (bool)$connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['quote_id'])
                ->where('quote_id = ?', $quoteId)
        );
    }

    /**
     * The customer's newest active cart that is not an express cart, as a row of the quote table
     *
     * @param int $customerId
     * @param array $storeIds Store ids the cart may belong to; ['*'] or [0] for all stores
     *
     * @return array|null
     */
    public function findRegularCart(int $customerId, array $storeIds): ?array
    {
        if ($storeIds === []) {
            return null;
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['quote' => $this->resource->getTableName('quote')])
            ->joinLeft(
                ['express' => $this->resource->getTableName(self::TABLE)],
                'express.quote_id = quote.entity_id',
                []
            )
            ->where('quote.customer_id = ?', $customerId)
            ->where('quote.is_active = ?', 1)
            ->where('express.quote_id IS NULL')
            ->order('quote.updated_at ' . Select::SQL_DESC)
            ->limit(1);
        if ($storeIds !== ['*'] && $storeIds !== [0]) {
            $select->where('quote.store_id IN (?)', $storeIds);
        }

        $row = $connection->fetchRow($select);

        return $row ?: null;
    }

    /**
     * Close the customer's open express carts except the newest one
     *
     * Runs after the new cart is active, so two carts created at the same time end with only the
     * newest open.
     *
     * @param int $customerId
     *
     * @return void
     */
    private function closeEarlierCarts(int $customerId): void
    {
        $connection = $this->resource->getConnection();
        $quoteIds = $connection->fetchCol(
            $connection->select()
                ->from(['express' => $this->resource->getTableName(self::TABLE)], ['quote_id'])
                ->join(['quote' => $this->resource->getTableName('quote')], 'quote.entity_id = express.quote_id', [])
                ->where('express.customer_id = ?', $customerId)
                ->where('quote.is_active = ?', 1)
                ->order('express.quote_id ' . Select::SQL_DESC)
        );
        foreach (array_slice($quoteIds, 1) as $quoteId) {
            $quote = $this->cartRepository->get((int)$quoteId);
            $quote->setIsActive(false);
            $this->cartRepository->save($quote);
        }
    }
}
