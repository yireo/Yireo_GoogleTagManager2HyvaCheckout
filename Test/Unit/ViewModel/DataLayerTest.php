<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Unit\ViewModel;

use PHPUnit\Framework\TestCase;
use Yireo\GoogleTagManager2\DataLayer\Event\BeginCheckout;
use Yireo\GoogleTagManager2HyvaCheckout\DataLayer\CheckoutEventPusher;
use Yireo\GoogleTagManager2HyvaCheckout\ViewModel\DataLayer;

class DataLayerTest extends TestCase
{
    private const BEGIN_CHECKOUT = ['event' => 'begin_checkout'];
    private const SHIPPING = ['event' => 'add_shipping_info', 'ecommerce' => ['shipping_tier' => 'flatrate_flatrate']];
    private const PAYMENT = ['event' => 'add_payment_info', 'ecommerce' => ['payment_type' => 'checkmo']];

    public function testPreselectedMethodsAreAddedAfterBeginCheckout(): void
    {
        $viewModel = $this->createViewModel(self::SHIPPING, self::PAYMENT, [true, true]);

        $this->assertSame([self::BEGIN_CHECKOUT, self::SHIPPING, self::PAYMENT], $viewModel->getInitialEvents());
    }

    public function testEventsThatShouldNotBePushedAreSkipped(): void
    {
        $viewModel = $this->createViewModel(self::SHIPPING, self::PAYMENT, [false, true]);

        $this->assertSame([self::BEGIN_CHECKOUT, self::PAYMENT], $viewModel->getInitialEvents());
    }

    public function testBeginCheckoutIsAlwaysPushed(): void
    {
        $viewModel = $this->createViewModel([], [], [false, false]);

        $this->assertSame([self::BEGIN_CHECKOUT], $viewModel->getInitialEvents());
    }

    /**
     * @param array<string, mixed> $shippingEvent
     * @param array<string, mixed> $paymentEvent
     * @param bool[] $shouldPush
     */
    private function createViewModel(array $shippingEvent, array $paymentEvent, array $shouldPush): DataLayer
    {
        $beginCheckout = $this->createMock(BeginCheckout::class);
        $beginCheckout->method('get')->willReturn(self::BEGIN_CHECKOUT);

        $checkoutEventPusher = $this->createMock(CheckoutEventPusher::class);
        $checkoutEventPusher->method('getAddShippingInfoEvent')->willReturn($shippingEvent);
        $checkoutEventPusher->method('getAddPaymentInfoEvent')->willReturn($paymentEvent);
        $checkoutEventPusher->expects($this->exactly(2))->method('shouldPush')
            ->willReturnCallback(function (array $event) use ($shippingEvent, $shouldPush): bool {
                return $event === $shippingEvent ? $shouldPush[0] : $shouldPush[1];
            });

        return new DataLayer($beginCheckout, $checkoutEventPusher);
    }
}
