<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\MageWire;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ObjectManager;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use PHPUnit\Framework\TestCase;
use Yireo\GoogleTagManager2HyvaCheckout\MageWire\Checkout;
use Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\Stub\CheckoutComponentSpy;

/**
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 * @magentoDbIsolation enabled
 */
class CheckoutTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_shipping_method.php
     */
    public function testShippingMethodPushesAddShippingInfo(): void
    {
        $this->givenSessionQuote('test_order_1');

        $component = $this->createComponent();
        $component->triggerShippingMethod(method: 'flatrate', carrier: 'flatrate', code: 'flatrate_flatrate');

        $this->assertCount(1, $component->dispatched);
        [$eventName, $event] = $component->dispatched[0];
        $this->assertSame('ga:trigger-event', $eventName);
        $this->assertSame('add_shipping_info', $event['event']);
        $this->assertSame('flatrate_flatrate', $event['ecommerce']['shipping_tier']);
        $this->assertSame('USD', $event['ecommerce']['currency']);
        $this->assertNotEmpty($event['ecommerce']['items']);
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_payment_saved.php
     */
    public function testPaymentMethodPushesAddPaymentInfo(): void
    {
        $quote = $this->givenSessionQuote('test_order_1_with_payment');
        $paymentMethod = (string)$quote->getPayment()->getMethod();
        $this->assertNotSame('', $paymentMethod);

        $component = $this->createComponent();
        $component->triggerPaymentMethod(method: 'evil');

        $this->assertCount(1, $component->dispatched);
        $event = $component->dispatched[0][1];
        $this->assertSame('add_payment_info', $event['event']);
        $this->assertSame($paymentMethod, $event['ecommerce']['payment_type']);
        $this->assertSame($paymentMethod, $event['ecommerce']['payment_method']);
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_shipping_method.php
     */
    public function testIdenticalEventIsPushedOncePerCheckoutLoad(): void
    {
        $this->givenSessionQuote('test_order_1');

        $component = $this->createComponent();
        $component->triggerShippingMethod();
        $nextRequestComponent = $this->createComponent();
        $nextRequestComponent->triggerShippingMethod();

        $this->assertCount(1, $component->dispatched);
        $this->assertSame([], $nextRequestComponent->dispatched);

        $reloadedComponent = $this->createComponent();
        $reloadedComponent->mount();
        $reloadedComponent->triggerShippingMethod();

        $this->assertCount(1, $reloadedComponent->dispatched);
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_address_saved.php
     */
    public function testQuoteWithoutShippingMethodPushesNothing(): void
    {
        $quote = $this->givenSessionQuote('test_order_1');
        $this->assertEmpty($quote->getShippingAddress()->getShippingMethod());

        $component = $this->createComponent();
        $component->triggerShippingMethod();

        $this->assertSame([], $component->dispatched);
    }

    public function testNoQuotePushesNothing(): void
    {
        $component = $this->createComponent();
        $component->triggerShippingMethod();
        $component->triggerPaymentMethod();

        $this->assertSame([], $component->dispatched);
    }

    public function testDeletedQuotePushesNothing(): void
    {
        $this->getCheckoutSession()->setQuoteId(999999);

        $component = $this->createComponent();
        $component->triggerShippingMethod();
        $component->triggerPaymentMethod();

        $this->assertSame([], $component->dispatched);
    }

    public function testComponentIsCreatedByObjectManager(): void
    {
        $this->assertInstanceOf(Checkout::class, ObjectManager::getInstance()->create(Checkout::class));
    }

    private function givenSessionQuote(string $reservedOrderId): Quote
    {
        $objectManager = ObjectManager::getInstance();
        $quoteFactory = $objectManager->get(QuoteFactory::class);
        $quoteResource = $objectManager->get(QuoteResource::class);
        $this->assertInstanceOf(QuoteFactory::class, $quoteFactory);
        $this->assertInstanceOf(QuoteResource::class, $quoteResource);

        $quote = $quoteFactory->create();
        $quoteResource->load($quote, $reservedOrderId, 'reserved_order_id');
        $this->assertGreaterThan(0, (int)$quote->getId(), 'Quote ' . $reservedOrderId . ' exists');

        $this->getCheckoutSession()->replaceQuote($quote);

        return $quote;
    }

    private function getCheckoutSession(): CheckoutSession
    {
        $checkoutSession = ObjectManager::getInstance()->get(CheckoutSession::class);
        $this->assertInstanceOf(CheckoutSession::class, $checkoutSession);

        return $checkoutSession;
    }

    private function createComponent(): CheckoutComponentSpy
    {
        $component = ObjectManager::getInstance()->create(CheckoutComponentSpy::class);
        $this->assertInstanceOf(CheckoutComponentSpy::class, $component);

        return $component;
    }
}
