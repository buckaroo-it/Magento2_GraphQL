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

namespace Buckaroo\Magento2Graphql\Resolver;

use Buckaroo\Magento2\Model\PartialPayment\Instrument\VoucherFactory;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\PartialPayment\Applier;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;

/**
 * buckarooProcessVoucherTransaction: pay part of the cart with a Buckaroo voucher
 */
class VoucherTransactionResolver extends AbstractCartResolver
{
    /**
     * @var VoucherFactory
     */
    private VoucherFactory $voucherFactory;

    /**
     * @var Applier
     */
    private Applier $applier;

    /**
     * @param GetCartForUser $getCartForUser
     * @param VoucherFactory $voucherFactory
     * @param Applier $applier
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        GetCartForUser $getCartForUser,
        VoucherFactory $voucherFactory,
        Applier $applier,
        ErrorMapper $errorMapper
    ) {
        parent::__construct($getCartForUser, $errorMapper);
        $this->voucherFactory = $voucherFactory;
        $this->applier = $applier;
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        parent::resolve($field, $context, $info, $value, $args);

        foreach (['voucher_code', 'cart_id'] as $name) {
            if (!isset($args['input'][$name]) || !is_string($args['input'][$name])
                || trim($args['input'][$name]) === ''
            ) {
                throw $this->errorMapper->create(ErrorCode::VALIDATION, __('Parameter `%1` is required', $name));
            }
        }

        $quote = $this->getQuote($args['input']['cart_id'], $context);

        return $this->applier->apply(
            $quote,
            $this->voucherFactory->create(['code' => trim($args['input']['voucher_code'])])
        );
    }
}
