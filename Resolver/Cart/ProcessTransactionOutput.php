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
use Buckaroo\Magento2\Model\Transaction\Status\ProcessResponse;
use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Magento\Sales\Api\OrderRepositoryInterface;
use Buckaroo\Magento2\Model\Service\Order as OrderService;
use Buckaroo\Magento2Graphql\Model\CartRestorer;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;

/**
 * Order output class
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveParameterList)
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
     * @var OrderService
     */
    private OrderService $orderService;

    /**
     * @var \Magento\Framework\Encryption\Encryptor
     */
    protected $encryptor;

    /**
     * @var CartRestorer
     */
    private CartRestorer $cartRestorer;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @param ProcessResponse $processResponse
     * @param TransactionStatusResponseInterfaceFactory $transactionResponseInterfaceFactory
     * @param Json $client
     * @param Log $logger
     * @param Account $accountConfig
     * @param PaymentToken $paymentToken
     * @param OrderRepositoryInterface $orderRepository
     * @param OrderService $orderService
     * @param Encryptor $encryptor
     * @param CartRestorer $cartRestorer
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        ProcessResponse $processResponse,
        TransactionStatusResponseInterfaceFactory $transactionResponseInterfaceFactory,
        Json $client,
        Log $logger,
        Account $accountConfig,
        PaymentToken $paymentToken,
        OrderRepositoryInterface $orderRepository,
        OrderService $orderService,
        Encryptor $encryptor,
        CartRestorer $cartRestorer,
        ErrorMapper $errorMapper
    ) {
        $this->logger = $logger;
        $this->processResponse = $processResponse;
        $this->client = $client;
        $this->transactionResponseInterfaceFactory = $transactionResponseInterfaceFactory;
        $this->accountConfig = $accountConfig;
        $this->paymentToken = $paymentToken;
        $this->orderRepository = $orderRepository;
        $this->orderService = $orderService;
        $this->encryptor = $encryptor;
        $this->cartRestorer = $cartRestorer;
        $this->errorMapper = $errorMapper;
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

            $response = $this->doRequest($transactionKey, $order);
            $result = $this->processResponse->process($response, $order);
            if (!is_array($result)) {
                return $result;
            }

            $status = $result['payment_status'] ?? null;
            // An order the plugin keeps open (paid meanwhile, outcome not confirmed) is not sent back to the cart
            $cancelled = $status === 'failed' && $this->cancelOrder($order, (int)$response->getStatusCode());
            $cartId = $cancelled ? $this->cartRestorer->restore($order) : null;

            return $result + [
                'order_number'             => $status === 'success' ? (string)$order->getIncrementId() : null,
                'cart_id'                  => $cartId,
                'redirect_to_success_page' => $status === 'success',
                'redirect_to_cart'         => $cancelled,
                'awaiting_confirmation'    => $status === 'processing' || ($status === 'failed' && !$cancelled),
            ];
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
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
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function getOrder($paymentToken, int $userId): Order
    {
        $orderId = $this->paymentToken->getOrderId($paymentToken);
        $order = $orderId !== null ? $this->orderRepository->get($orderId) : null;

        $customerId = $order ? (int)$order->getCustomerId() : 0;
        if (!$order instanceof Order || ($customerId > 0 && $customerId !== $userId)) {
            throw $this->errorMapper->create(ErrorCode::NOT_FOUND, __('No order found for this payment token'));
        }

        return $order;
    }

    /**
     * Cancel the order through the plugin's cancel path, as a failed return in the Luma checkout does
     *
     * ProcessResponse only cancels the order object in memory. The plugin's Order service cancels and
     * saves it under the order lock the push uses, and leaves it alone when it is invoiced, paid or
     * waiting for Buckaroo's confirmation of an unknown outcome.
     *
     * @param Order $order
     * @param int $statusCode
     * @return bool false when the order must stay open, so its cart is not given back
     */
    private function cancelOrder(Order $order, int $statusCode): bool
    {
        try {
            return $this->orderService->cancel($order, $statusCode);
        } catch (\Throwable $th) {
            // The status itself is still reported; the push or the cancel cron can cancel the order later
            $this->logger->addError(sprintf(
                '%s|order %s|cancel failed: %s',
                __METHOD__,
                $order->getIncrementId(),
                $th->getMessage()
            ));
            return false;
        }
    }

    /**
     * Buckaroo transaction key of the order's payment
     *
     * @param Order $order
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function getTransactionKey(Order $order): string
    {
        $payment = $order->getPayment();
        $key = $payment ? (string)($payment->getAdditionalInformation('buckaroo_original_transaction_key')
            ?: $payment->getLastTransId()) : '';

        if ($key === '') {
            throw $this->errorMapper->create(ErrorCode::NOT_FOUND, __('No Buckaroo transaction found for this order'));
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
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    protected function doRequest(string $transaction_id, Order $order): TransactionStatusResponseInterface
    {
        $store = $order->getStore();
        $secretKey = $this->encryptor->decrypt((string)$this->accountConfig->getSecretKey($store));
        $websiteKey = $this->encryptor->decrypt((string)$this->accountConfig->getMerchantKey($store));
        if ($secretKey === '' || $websiteKey === '') {
            throw $this->errorMapper->configurationError();
        }

        $this->client->setSecretKey($secretKey);
        $this->client->setWebsiteKey($websiteKey);

        $data = $this->client->doStatusRequest($transaction_id, $this->getMode($order));
        if (!is_array($data) || empty($data)) {
            throw $this->errorMapper->create(ErrorCode::UNKNOWN, __('Unable to get order details'));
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
