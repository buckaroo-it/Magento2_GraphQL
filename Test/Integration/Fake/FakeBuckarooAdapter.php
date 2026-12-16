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

use Buckaroo\Magento2\Model\Adapter\BuckarooAdapter;
use Buckaroo\Transaction\Response\TransactionResponse;

/**
 * The plugin's Buckaroo adapter without the HTTP call: answers each request with the next queued response
 */
class FakeBuckarooAdapter extends BuckarooAdapter
{
    /**
     * @var array[] Requests sent, as ['action' => ..., 'method' => ..., 'data' => ...]
     */
    public array $requests = [];

    /**
     * @var callable[] fn(array $data, string $method): array, one per expected request
     */
    private array $answers = [];

    /**
     * @var array[] Status lookups by transaction key, as built by BuckarooResponses::status()
     */
    public array $statuses = [];

    /**
     * @var string[] Transaction keys whose status was looked up, in order
     */
    public array $statusRequests = [];

    /**
     * Forget the requests and answers of an earlier test; the object manager keeps one instance per run
     *
     * @return void
     */
    public function reset(): void
    {
        $this->requests = [];
        $this->answers = [];
        $this->statuses = [];
        $this->statusRequests = [];
    }

    /**
     * Queue the answer to the next request
     *
     * @param callable $answer
     * @return $this
     */
    public function willAnswer(callable $answer): self
    {
        $this->answers[] = $answer;
        return $this;
    }

    /**
     * @inheritdoc
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function execute(string $action, string $method, array $data, ?string $sdkMethod = null): TransactionResponse
    {
        $this->requests[] = ['action' => $action, 'method' => $method, 'data' => $data];
        $answer = array_shift($this->answers);
        if ($answer === null) {
            throw new \LogicException(sprintf('Unexpected Buckaroo request: %s %s', $action, $method));
        }

        return new TransactionResponse(null, $answer($data, $method));
    }

    /**
     * @inheritdoc
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function getTransactionStatus(
        string $method,
        ?int $orderStoreId,
        string $transactionKey,
        ?bool $originalTransactionWasTest = null
    ): TransactionResponse {
        $this->statusRequests[] = $transactionKey;
        if (!isset($this->statuses[$transactionKey])) {
            throw new \LogicException(sprintf('Unexpected Buckaroo status request: %s', $transactionKey));
        }

        return new TransactionResponse(null, $this->statuses[$transactionKey]);
    }
}
