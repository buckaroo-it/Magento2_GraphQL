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

use Magento\Quote\Model\Quote;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Buckaroo\Magento2\Helper\PaymentGroupTransaction;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Buckaroo\Magento2Graphql\Resolver\AbstractCartResolver;

class GiftcardTransactionListResolver extends AbstractCartResolver
{
    /**
     * @var GetCartForUser
     */
    protected $getCartForUser;

    /**
     * @var \Buckaroo\Magento2\Helper\PaymentGroupTransaction
     */
    protected $groupTransaction;

    /**
     * @param GetCartForUser $getCartForUser
     * @param PaymentGroupTransaction $groupTransaction
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        GetCartForUser $getCartForUser,
        PaymentGroupTransaction $groupTransaction,
        ErrorMapper $errorMapper
    ) {
        parent::__construct($getCartForUser, $errorMapper);
        $this->groupTransaction = $groupTransaction;
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        parent::resolve($field, $context, $info, $value, $args);

        try {
            $quote = $this->getQuote($args['cart_id'], $context);
            return $this->getResponse(
                $quote
            );
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
        }
    }

    /**
     * The giftcard transactions output for the cart
     *
     * @param Quote $quote
     * @return array
     */
    protected function getResponse(Quote $quote)
    {
        return [
            'remainder_amount' => $this->getRemainderAmount($quote),
            'already_paid' => $this->getAlreadyPaid($quote),
            'transactions' => $this->getTransactions($quote),
            'quote' => $quote
        ];
    }
    /**
     * Get RemainderAmount
     *
     * @api
     * @param Quote $quote
     * @return float
     */
    protected function getRemainderAmount(Quote $quote)
    {
        return $quote->getGrandTotal() - $this->getAlreadyPaid($quote);
    }
    /**
     * Get AlreadyPaid
     *
     * @api
     * @param Quote $quote
     * @return float
     */
    protected function getAlreadyPaid(Quote $quote)
    {
        return $this->groupTransaction->getGroupTransactionAmount(
            $quote->getReservedOrderId()
        );
    }
    /**
     * Get the list of transactions for this cart
     *
     * @param Quote $quote
     * @return array
     */
    protected function getTransactions(Quote $quote)
    {
        return $this->formatFound(
            $this->groupTransaction->getActiveItemsWithName(
                $quote->getReservedOrderId()
            )
        );
    }

    /**
     * Format data for json response
     *
     * @param array $collection
     *
     * @return array
     */
    protected function formatFound(array $collection)
    {
        return array_map(function ($item) {
            return [
                'model' => $item
            ];
        }, $collection);
    }
}
