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

    public function testInlineScriptIsRegisteredWithHyvaCsp(): void
    {
        $hyvaCsp = new class {
            /** @var string[] */
            public array $bufferedOutput = [];

            public function registerInlineScript(): void
            {
                $this->bufferedOutput[] = (string)ob_get_contents();
            }
        };

        $html = $this->render(['event' => 'begin_checkout'], ['hyvaCsp' => $hyvaCsp]);

        $this->assertCount(1, $hyvaCsp->bufferedOutput, 'Inline script is registered once');
        $this->assertStringEndsWith('</script>', trim($hyvaCsp->bufferedOutput[0]));
        $this->assertStringContainsString("window.addEventListener('ga:trigger-event'", $hyvaCsp->bufferedOutput[0]);
        $this->assertStringContainsString('</script>', $html);
    }

    public function testRendersWithoutHyvaCsp(): void
    {
        $html = $this->render(['event' => 'begin_checkout']);

        $this->assertStringContainsString("window.addEventListener('ga:trigger-event'", $html);
        $this->assertSame(['event' => 'begin_checkout'], $this->getBeginCheckout($html));
    }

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

    /**
     * @param array<string, mixed> $event
     * @param array<string, object> $variables
     */
    private function render(array $event, array $variables = []): string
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
        $this->assertInstanceOf(Template::class, $block);

        foreach ($variables as $name => $value) {
            $block->assign($name, $value);
        }

        return $block->toHtml();
    }

    /**
     * @return array<string, mixed>
     */
    private function getBeginCheckout(string $html): array
    {
        $pattern = "#yireoGoogleTagManager2Pusher\((\{.*?\}|\[\]), 'Hyva Checkout'\);#s";
        $json = preg_match($pattern, $html, $matches) === 1 ? $matches[1] : '';
        $this->assertNotSame('', $json, 'begin_checkout JSON is rendered');
        $data = json_decode($json, true);
        $this->assertIsArray($data);

        return $data;
    }
}
