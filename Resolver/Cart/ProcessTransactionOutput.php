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

namespace Buckaroo\Magento2Graphql\Resolver\Cart;

use Buckaroo\Magento2\Logging\Log;
use Magento\Framework\Encryption\Encryptor;
use Buckaroo\Magento2\Gateway\Http\Client\Json;
use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Buckaroo\Magento2\Api\Data\TransactionStatusResponseInterface;
use Buckaroo\Magento2\Api\Data\TransactionStatusResponseInterfaceFactory;
use Buckaroo\Magento2\Helper\Data as BuckarooData;
use Buckaroo\Magento2\Observer\AddInTestModeMessage;
use Magento\Sales\Model\Order;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Buckaroo\Magento2\Model\Transaction\Status\ProcessResponse;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Magento\Sales\Api\OrderRepositoryInterface;

/**
 * Order output class
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ProcessTransactionOutput implements ResolverInterface
{

    /**
     * @var Log
     */
    private $logger;

    /**
     * @var \Buckaroo\Magento2\Model\Transaction\Status\ProcessResponse
     */
    protected $processResponse;

    /**
     * @var \Buckaroo\Magento2\Gateway\Http\Client\Json
     */
    protected $client;

    /**
     * @var TransactionStatusResponseInterfaceFactory
     */
    protected $transactionResponseInterfaceFactory;

    /**
     * @var \Buckaroo\Magento2\Model\ConfigProvider\Account
     */
    protected $accountConfig;

    /**
     * @var PaymentToken
     */
    private PaymentToken $paymentToken;

    /**
     * @var OrderRepositoryInterface
     */
    private OrderRepositoryInterface $orderRepository;

    /**
     * @var \Magento\Framework\Encryption\Encryptor
     */
    protected $encryptor;

    /**
     * @param ProcessResponse $processResponse
     * @param TransactionStatusResponseInterfaceFactory $transactionResponseInterfaceFactory
     * @param Json $client
     * @param Log $logger
     * @param Account $accountConfig
     * @param PaymentToken $paymentToken
     * @param OrderRepositoryInterface $orderRepository
     * @param Encryptor $encryptor
     */
    public function __construct(
        ProcessResponse $processResponse,
        TransactionStatusResponseInterfaceFactory $transactionResponseInterfaceFactory,
        Json $client,
        Log $logger,
        Account $accountConfig,
        PaymentToken $paymentToken,
        OrderRepositoryInterface $orderRepository,
        Encryptor $encryptor
    ) {
        $this->logger = $logger;
        $this->processResponse = $processResponse;
        $this->client = $client;
        $this->transactionResponseInterfaceFactory = $transactionResponseInterfaceFactory;
        $this->accountConfig = $accountConfig;
        $this->paymentToken = $paymentToken;
        $this->orderRepository = $orderRepository;
        $this->encryptor = $encryptor;
    }

    /**
     * @inheritdoc
     */
    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ) {
        try {
            $order = $this->getOrder($args['input']['payment_token'] ?? null, (int)$context->getUserId());
            $transactionKey = $this->getTransactionKey($order);

            return $this->processResponse->process(
                $this->doRequest($transactionKey, $order),
                $order
            );
        } catch (GraphQlInputException $e) {
            $this->logger->addDebug((string)$e);
            throw $e;
        } catch (\Throwable $th) {
            $this->logger->addDebug((string)$th);
            throw new GraphQlInputException(
                __('Unknown buckaroo error occurred')
            );
        }
    }

    /**
     * Get the order the payment token was issued for, if the caller may see it
     *
     * Customer orders also need the token of that customer. Not found and not allowed get the same
     * answer, so the response does not reveal whether an order exists.
     *
     * @param mixed $paymentToken
     * @param int $userId
     * @return Order
     * @throws GraphQlInputException
     */
    private function getOrder($paymentToken, int $userId): Order
    {
        $orderId = $this->paymentToken->getOrderId($paymentToken);
        $order = $orderId !== null ? $this->orderRepository->get($orderId) : null;

        $customerId = $order ? (int)$order->getCustomerId() : 0;
        if (!$order instanceof Order || ($customerId > 0 && $customerId !== $userId)) {
            throw new GraphQlInputException(__('No order found for this payment token'));
        }

        return $order;
    }

    /**
     * Buckaroo transaction key of the order's payment
     *
     * @param Order $order
     * @return string
     * @throws GraphQlInputException
     */
    private function getTransactionKey(Order $order): string
    {
        $payment = $order->getPayment();
        $key = $payment ? (string)($payment->getAdditionalInformation('buckaroo_original_transaction_key')
            ?: $payment->getLastTransId()) : '';

        if ($key === '') {
            throw new GraphQlInputException(__('No Buckaroo transaction found for this order'));
        }

        return $key;
    }

    /**
     * Do a Buckaroo status request for the transaction, with the keys and mode of the order's store
     *
     * @param string $transaction_id
     * @param Order  $order
     *
     * @return TransactionStatusResponseInterface
     * @throws GraphQlNoSuchEntityException
     */
    protected function doRequest(string $transaction_id, Order $order): TransactionStatusResponseInterface
    {
        $store = $order->getStore();

        $this->client->setSecretKey(
            $this->encryptor->decrypt(
                (string)$this->accountConfig->getSecretKey($store)
            )
        );
        $this->client->setWebsiteKey(
            $this->encryptor->decrypt(
                (string)$this->accountConfig->getMerchantKey($store)
            )
        );

        $data = $this->client->doStatusRequest($transaction_id, $this->getMode($order));
        if (!is_array($data) || empty($data)) {
            throw new GraphQlNoSuchEntityException(
                __('Unable to get order details')
            );
        }

        return $this->transactionResponseInterfaceFactory->create(
            ["data" => $data]
        );
    }

    /**
     * The mode the order was paid in; the account mode of its store when the payment did not record it
     *
     * @param Order $order
     *
     * @return int
     */
    private function getMode(Order $order): int
    {
        $payment = $order->getPayment();
        $wasTest = $payment ? $payment->getAdditionalInformation(AddInTestModeMessage::PAYMENT_IN_TEST_MODE) : null;

        if ($wasTest !== null) {
            return $wasTest ? BuckarooData::MODE_TEST : BuckarooData::MODE_LIVE;
        }

        return (int)$this->accountConfig->getActive($order->getStore()) === BuckarooData::MODE_LIVE
            ? BuckarooData::MODE_LIVE
            : BuckarooData::MODE_TEST;
    }
}
