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

namespace Buckaroo\Magento2Graphql\Test\Integration\Fake;

use Buckaroo\Magento2\Gateway\Http\Client\Json;

/**
 * The plugin's status client without the HTTP call
 */
class FakeStatusClient extends Json
{
    /**
     * @var array<string, array> Status response per transaction key
     */
    public array $statuses = [];

    /**
     * @var string[] Transaction keys asked for
     */
    public array $asked = [];

    /**
     * Forget the statuses and lookups of an earlier test; the object manager keeps one instance per run
     *
     * @return void
     */
    public function reset(): void
    {
        $this->statuses = [];
        $this->asked = [];
    }

    /**
     * @inheritdoc
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function doStatusRequest($transactionId, $mode)
    {
        $this->asked[] = (string)$transactionId;
        if (!isset($this->statuses[$transactionId])) {
            throw new \LogicException('Unexpected status request for ' . $transactionId);
        }
        return $this->statuses[$transactionId];
    }
}
