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

namespace Buckaroo\Magento2Graphql\Model\Error;

use Magento\Framework\Phrase;

/**
 * A placeOrder error with its Buckaroo code, keeping the other extensions of Magento's own error
 *
 * Magento 2.4.9 copies error_code into placeOrder.errors, so it holds the Buckaroo code as well.
 */
class PlaceOrderException extends InputException
{
    /**
     * @var array
     */
    private array $coreExtensions;

    /**
     * @param Phrase $phrase
     * @param string $errorCode
     * @param \Exception $cause Magento's placeOrder error
     * @param array $coreExtensions The extensions of Magento's placeOrder error
     */
    public function __construct(Phrase $phrase, string $errorCode, \Exception $cause, array $coreExtensions)
    {
        $this->coreExtensions = $coreExtensions;
        parent::__construct($phrase, $errorCode, $cause);
    }

    /**
     * Magento's extensions with the Buckaroo error code in code and error_code
     *
     * @return array
     */
    public function getExtensions(): array
    {
        $extensions = parent::getExtensions();
        $extensions['error_code'] = $extensions['code'];

        return array_merge($this->coreExtensions, $extensions);
    }
}
