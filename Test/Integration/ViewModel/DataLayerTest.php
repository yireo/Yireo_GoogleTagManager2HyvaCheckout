<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\ViewModel;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ObjectManager;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use PHPUnit\Framework\TestCase;
use Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\Stub\CheckoutComponentSpy;
use Yireo\GoogleTagManager2HyvaCheckout\ViewModel\DataLayer;

/**
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 * @magentoDbIsolation enabled
 */
class DataLayerTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_shipping_method.php
     */
    public function testPreselectedShippingMethodIsPushedOnceOnPageLoad(): void
    {
        $this->givenSessionQuote('test_order_1');
        $component = $this->createComponent();
        $component->mount();

        $events = $this->getEventsByName($this->createViewModel()->getInitialEvents());

        $this->assertSame('begin_checkout', array_key_first($events));
        $this->assertArrayHasKey('add_shipping_info', $events);
        $this->assertSame('flatrate_flatrate', $events['add_shipping_info']['ecommerce']['shipping_tier']);
        $this->assertNotEmpty($events['add_shipping_info']['ecommerce']['items']);

        $component->triggerShippingMethod(method: 'flatrate', carrier: 'flatrate', code: 'flatrate_flatrate');
        $this->assertSame([], $component->dispatched, 'Listener does not push the preselected method again');
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_payment_saved.php
     */
    public function testPreselectedPaymentMethodIsPushedOnceOnPageLoad(): void
    {
        $quote = $this->givenSessionQuote('test_order_1_with_payment');
        $paymentMethod = (string)$quote->getPayment()->getMethod();
        $this->assertNotSame('', $paymentMethod);
        $component = $this->createComponent();
        $component->mount();

        $events = $this->getEventsByName($this->createViewModel()->getInitialEvents());

        $this->assertArrayHasKey('add_payment_info', $events);
        $this->assertSame($paymentMethod, $events['add_payment_info']['ecommerce']['payment_type']);

        $component->triggerPaymentMethod(method: $paymentMethod);
        $this->assertSame([], $component->dispatched, 'Listener does not push the preselected method again');
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_address_saved.php
     */
    public function testQuoteWithoutMethodsOnlyPushesBeginCheckout(): void
    {
        $quote = $this->givenSessionQuote('test_order_1');
        $quote->getPayment()->setMethod(null);
        $this->assertEmpty($quote->getShippingAddress()->getShippingMethod());

        $events = $this->createViewModel()->getInitialEvents();

        $this->assertSame(['begin_checkout'], array_column($events, 'event'));
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_shipping_method.php
     */
    public function testReloadPushesPreselectedMethodAgain(): void
    {
        $this->givenSessionQuote('test_order_1');

        $this->createComponent()->mount();
        $firstLoad = $this->getEventsByName($this->createViewModel()->getInitialEvents());
        $sameLoad = $this->getEventsByName($this->createViewModel()->getInitialEvents());
        $this->createComponent()->mount();
        $reload = $this->getEventsByName($this->createViewModel()->getInitialEvents());

        $this->assertArrayHasKey('add_shipping_info', $firstLoad);
        $this->assertArrayNotHasKey('add_shipping_info', $sameLoad);
        $this->assertArrayHasKey('add_shipping_info', $reload);
    }

    public function testNoQuoteOnlyPushesBeginCheckout(): void
    {
        $events = $this->createViewModel()->getInitialEvents();

        $this->assertSame(['begin_checkout'], array_column($events, 'event'));
    }

    /**
     * @param array<int, array<string, mixed>> $events
     * @return array<string, array<string, mixed>>
     */
    private function getEventsByName(array $events): array
    {
        $eventsByName = [];
        foreach ($events as $event) {
            $eventName = (string)$event['event'];
            $this->assertArrayNotHasKey($eventName, $eventsByName, $eventName . ' is pushed only once');
            $eventsByName[$eventName] = $event;
        }

        return $eventsByName;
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

        $checkoutSession = $objectManager->get(CheckoutSession::class);
        $this->assertInstanceOf(CheckoutSession::class, $checkoutSession);
        $checkoutSession->replaceQuote($quote);

        return $checkoutSession->getQuote();
    }

    private function createViewModel(): DataLayer
    {
        $viewModel = ObjectManager::getInstance()->create(DataLayer::class);
        $this->assertInstanceOf(DataLayer::class, $viewModel);

        return $viewModel;
    }

    private function createComponent(): CheckoutComponentSpy
    {
        $component = ObjectManager::getInstance()->create(CheckoutComponentSpy::class);
        $this->assertInstanceOf(CheckoutComponentSpy::class, $component);

        return $component;
    }
}
