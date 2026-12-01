<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\Block;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\GoogleTagManager2\DataLayer\Event\BeginCheckout;
use Yireo\GoogleTagManager2HyvaCheckout\ViewModel\DataLayer as DataLayerViewModel;

/**
 * @magentoAppArea frontend
 */
class DataLayerTemplateTest extends TestCase
{
    private const PAYLOAD = 'GTM2 </script><script>alert(1)</script> <!--<script> Product';

    public function testBeginCheckoutJsonIsHtmlSafe(): void
    {
        $html = $this->render([
            'event' => 'begin_checkout',
            'ecommerce' => ['items' => [['item_name' => self::PAYLOAD]]],
        ]);

        $this->assertStringNotContainsString(self::PAYLOAD, $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertSame(1, substr_count($html, '</script>'), 'Only the closing tag of the inline script');
        $this->assertSame(self::PAYLOAD, $this->getBeginCheckout($html)['ecommerce']['items'][0]['item_name']);
    }

    public function testInvalidUtf8IsSubstituted(): void
    {
        $html = $this->render(['event' => 'begin_checkout', 'ecommerce' => ['coupon' => "Caf\xE9"]]);

        $this->assertSame("Caf\u{FFFD}", $this->getBeginCheckout($html)['ecommerce']['coupon']);
    }

    public function testUnencodableEventFallsBackToEmptyObject(): void
    {
        $html = $this->render(['event' => 'begin_checkout', 'ecommerce' => ['value' => NAN]]);

        $this->assertSame([], $this->getBeginCheckout($html));
    }

    public function testListenerForMagewireEventsIsRendered(): void
    {
        $html = $this->render(['event' => 'begin_checkout']);

        $this->assertStringContainsString("window.addEventListener('ga:trigger-event'", $html);
        $this->assertStringContainsString("yireoGoogleTagManager2Pusher(data, 'Hyva Checkout')", $html);
        $this->assertStringContainsString("yireoGoogleTagManager2Pusher(initialEvent, 'Hyva Checkout')", $html);
    }

    public function testViewModelEventsAreRenderedHtmlSafe(): void
    {
        $events = [
            ['event' => 'begin_checkout'],
            ['event' => 'add_shipping_info', 'ecommerce' => ['items' => [['item_name' => self::PAYLOAD]]]],
            ['event' => 'add_payment_info', 'ecommerce' => ['payment_type' => 'checkmo']],
        ];
        $viewModel = $this->createMock(DataLayerViewModel::class);
        $viewModel->expects($this->once())->method('getInitialEvents')->willReturn($events);

        $html = $this->renderBlock(['view_model' => $viewModel, 'begin_checkout_event' => $this->createBeginCheckout([
            'event' => 'begin_checkout',
            'ecommerce' => ['coupon' => 'not-used'],
        ])]);

        $this->assertStringNotContainsString(self::PAYLOAD, $html);
        $this->assertSame(1, substr_count($html, '</script>'), 'Only the closing tag of the inline script');
        $this->assertSame($events, $this->getInitialEvents($html));
    }

    public function testWithoutEventSourcesNoEventIsRendered(): void
    {
        $this->assertSame([], $this->getInitialEvents($this->renderBlock([])));
    }

    /**
     * @param array<string, mixed> $event
     */
    private function render(array $event): string
    {
        return $this->renderBlock(['begin_checkout_event' => $this->createBeginCheckout($event)]);
    }

    /**
     * @param array<string, mixed> $event
     */
    private function createBeginCheckout(array $event): BeginCheckout
    {
        $beginCheckout = $this->getMockBuilder(BeginCheckout::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $beginCheckout->method('get')->willReturn($event);

        return $beginCheckout;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderBlock(array $data): string
    {
        $layout = ObjectManager::getInstance()->create(LayoutInterface::class);
        $this->assertInstanceOf(LayoutInterface::class, $layout);
        $block = $layout->createBlock(Template::class, '', ['data' => [
            'template' => 'Yireo_GoogleTagManager2HyvaCheckout::data-layer.phtml',
        ] + $data]);

        return $block->toHtml();
    }

    /**
     * @return array<string, mixed>
     */
    private function getBeginCheckout(string $html): array
    {
        $events = $this->getInitialEvents($html);
        $this->assertCount(1, $events, 'Only begin_checkout is rendered');
        $this->assertIsArray($events[0]);

        return $events[0];
    }

    /**
     * @return array<int, mixed>
     */
    private function getInitialEvents(string $html): array
    {
        $json = preg_match('#const initialEvents = (\[.*?\]);\n#s', $html, $matches) === 1 ? $matches[1] : '';
        $this->assertNotSame('', $json, 'Initial events JSON is rendered');
        $data = json_decode($json, true);
        $this->assertIsArray($data);

        return $data;
    }
}
