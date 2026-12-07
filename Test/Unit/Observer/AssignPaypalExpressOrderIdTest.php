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

namespace Buckaroo\Magento2Graphql\Test\Unit\Observer;

use Buckaroo\Magento2Graphql\Observer\AssignPaypalExpressOrderId;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Payment\Model\InfoInterface;
use PHPUnit\Framework\TestCase;

class AssignPaypalExpressOrderIdTest extends TestCase
{
    public function testThePaypalOrderIdIsStored(): void
    {
        $payment = $this->createMock(InfoInterface::class);
        $payment->expects($this->once())->method('setAdditionalInformation')->with('express_order_id', '5O190127TN364715T');
        $payment->expects($this->never())->method('unsAdditionalInformation');

        $this->dispatch(['express_order_id' => ' 5O190127TN364715T ', 'buckaroo_payment_from' => 'graphQl'], $payment);
    }

    public function testANewGraphqlSelectionWithoutIdClearsAnEarlierOne(): void
    {
        $payment = $this->createMock(InfoInterface::class);
        $payment->expects($this->never())->method('setAdditionalInformation');
        $payment->expects($this->once())->method('unsAdditionalInformation')->with('express_order_id');

        $this->dispatch(['buckaroo_payment_from' => 'graphQl'], $payment);
    }

    public function testTheReimportWhilePlacingTheOrderKeepsTheId(): void
    {
        $payment = $this->createMock(InfoInterface::class);
        $payment->expects($this->never())->method('setAdditionalInformation');
        $payment->expects($this->never())->method('unsAdditionalInformation');

        $this->dispatch(null, $payment);
        $this->dispatch([], $payment);
    }

    /**
     * @param array|null $additionalData
     * @param InfoInterface $payment
     * @return void
     */
    private function dispatch(?array $additionalData, InfoInterface $payment): void
    {
        $data = new DataObject($additionalData === null ? [] : ['additional_data' => $additionalData]);
        $observer = new Observer(['event' => new Event(['data' => $data, 'payment_model' => $payment])]);

        (new AssignPaypalExpressOrderId())->execute($observer);
    }
}
