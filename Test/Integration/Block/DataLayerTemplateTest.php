<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\Block;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\GoogleTagManager2\DataLayer\Event\BeginCheckout;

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
        $this->assertStringContainsString("yireoGoogleTagManager2Pusher(beginCheckout, 'Hyva Checkout')", $html);
    }

    /**
     * @param array<string, mixed> $event
     */
    private function render(array $event): string
    {
        $beginCheckout = $this->getMockBuilder(BeginCheckout::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $beginCheckout->method('get')->willReturn($event);

        $layout = ObjectManager::getInstance()->create(LayoutInterface::class);
        $this->assertInstanceOf(LayoutInterface::class, $layout);
        $block = $layout->createBlock(Template::class, '', ['data' => [
            'template' => 'Yireo_GoogleTagManager2HyvaCheckout::data-layer.phtml',
            'begin_checkout_event' => $beginCheckout,
        ]]);

        return $block->toHtml();
    }

    /**
     * @return array<string, mixed>
     */
    private function getBeginCheckout(string $html): array
    {
        $json = preg_match('#const beginCheckout = (\{.*?\});\n#s', $html, $matches) === 1 ? $matches[1] : '';
        $this->assertNotSame('', $json, 'begin_checkout JSON is rendered');
        $data = json_decode($json, true);
        $this->assertIsArray($data);

        return $data;
    }
}
