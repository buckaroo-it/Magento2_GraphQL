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

namespace Buckaroo\Magento2Graphql\Resolver\Giftcard;

use Buckaroo\Magento2\Model\GroupTransaction;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\InputException;

/**
 * Base of the resolvers that read a field of a giftcard group transaction
 */
abstract class Base
{
    /**
     * A field of the group transaction in the parent value
     *
     * @param string $key
     * @param array $value
     * @return mixed
     * @throws InputException
     */
    public function getField(string $key, array $value)
    {
        if (empty($value['model']) || !$value['model'] instanceof GroupTransaction) {
            throw new InputException(__('Cannot find group transaction model'), ErrorCode::UNKNOWN);
        }

        /** @var GroupTransaction $groupTransaction */
        $groupTransaction = $value['model'];
        return $groupTransaction->getData($key);
    }
}
