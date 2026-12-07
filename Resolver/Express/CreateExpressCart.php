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

namespace Buckaroo\Magento2Graphql\Resolver\Express;

use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Express\ExpressCart;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

/**
 * New empty cart for an express payment from a product page, separate from the shopper's cart
 */
class CreateExpressCart implements ResolverInterface
{
    /**
     * @var ExpressCart
     */
    private ExpressCart $expressCart;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @param ExpressCart $expressCart
     * @param ErrorMapper $errorMapper
     */
    public function __construct(ExpressCart $expressCart, ErrorMapper $errorMapper)
    {
        $this->expressCart = $expressCart;
        $this->errorMapper = $errorMapper;
    }

    /**
     * @inheritdoc
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $extension = $context->getExtensionAttributes();
        $customerId = $extension->getIsCustomer() ? (int)$context->getUserId() : null;

        try {
            return $this->expressCart->create($customerId, (int)$extension->getStore()->getId());
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
        }
    }
}
