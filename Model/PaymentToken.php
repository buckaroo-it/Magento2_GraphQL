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

namespace Buckaroo\Magento2Graphql\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Payment token that ties buckarooPaymentTransactionStatus to the order it was issued for.
 *
 * placeOrder returns a token to the front end that placed the order, and the headless return URL
 * carries a fresh one; only their SHA-256 is stored, so the table alone does not give access to any
 * order. Every token issued for an order stays valid.
 */
class PaymentToken implements ResetAfterRequestInterface
{
    private const TABLE = 'buckaroo_graphql_payment_token';
    private const TOKEN_PATTERN = '/^[a-f0-9]{64}$/';

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * Tokens issued in this request, per order id, so order and orderV2 (and the return URL) share one
     *
     * @var array<int, string>
     */
    private array $issued = [];

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Issue the payment token for an order
     *
     * @param int $orderId
     * @return string
     */
    public function issue(int $orderId): string
    {
        if (isset($this->issued[$orderId])) {
            return $this->issued[$orderId];
        }

        $token = bin2hex(random_bytes(32));
        $this->resource->getConnection('sales')->insert(
            $this->resource->getTableName(self::TABLE, 'sales'),
            ['order_id' => $orderId, 'token_hash' => hash('sha256', $token)]
        );

        return $this->issued[$orderId] = $token;
    }

    /**
     * Get the order id a token was issued for
     *
     * @param mixed $token
     * @return int|null
     */
    public function getOrderId($token): ?int
    {
        if (!is_string($token) || !preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }

        $connection = $this->resource->getConnection('sales');
        $orderId = $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE, 'sales'), ['order_id'])
                ->where('token_hash = ?', hash('sha256', $token))
        );

        return $orderId !== false ? (int)$orderId : null;
    }

    /**
     * Forget the tokens of the previous request (GraphQL Application Server)
     *
     * @return void
     */
    public function _resetState(): void
    {
        $this->issued = [];
    }
}
