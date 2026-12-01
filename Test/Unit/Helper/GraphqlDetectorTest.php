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

namespace Buckaroo\Magento2Graphql\Test\Unit\Helper;

use Buckaroo\Magento2Graphql\Helper\GraphqlDetector;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GraphqlDetectorTest extends TestCase
{
    public static function markers(): array
    {
        return [
            'placeOrder flag (2.0.0)' => [['buckaroo_graphql_order' => true], true],
            'headless return URL (2.0.0)' => [['buckaroo_graphql_return_url' => 'https://shop/r'], true],
            'return URL of module 1.x' => [['buckaroo_return_url' => 'https://shop/r/cart'], true],
            'payment from GraphQL' => [['buckaroo_payment_from' => 'graphQl'], true],
            'storefront order' => [['buckaroo_original_transaction_key' => 'KEY'], false],
        ];
    }

    #[DataProvider('markers')]
    public function testRecognisesGraphqlOrdersOutsideAGraphqlRequest(array $additionalInformation, bool $expected): void
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getAdditionalInformation')->willReturn($additionalInformation);
        $order = $this->createMock(Order::class);
        $order->method('getPayment')->willReturn($payment);
        $request = $this->createMock(Http::class);
        $request->method('getRequestUri')->willReturn('/admin/sales/order_invoice/save');
        $request->method('getPathInfo')->willReturn('/admin/sales/order_invoice/save');

        $this->assertSame($expected, (new GraphqlDetector($request, $this->createMock(Registry::class)))->isGraphqlRequest($order));
    }
}
