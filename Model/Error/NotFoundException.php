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

use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\Phrase;

/**
 * A cart, order or transaction that does not exist or is not the caller's, with its Buckaroo error code
 */
class NotFoundException extends GraphQlNoSuchEntityException implements BuckarooErrorInterface
{
    /**
     * @var string
     */
    private string $errorCode;

    /**
     * @param Phrase $phrase
     * @param string $errorCode
     * @param \Exception|null $cause
     */
    public function __construct(Phrase $phrase, string $errorCode, ?\Exception $cause = null)
    {
        $this->errorCode = $errorCode;
        parent::__construct($phrase, $cause);
    }

    /**
     * @inheritdoc
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * Add the Buckaroo error code next to Magento's category
     *
     * @return array
     */
    public function getExtensions(): array
    {
        return array_merge(parent::getExtensions(), ['code' => $this->errorCode]);
    }
}
