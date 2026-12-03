<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\Layout;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use Yireo\GoogleTagManager2\DataLayer\Event\BeginCheckout;
use Yireo\GoogleTagManager2HyvaCheckout\MageWire\Checkout;
use Yireo\GoogleTagManager2HyvaCheckout\ViewModel\DataLayer;

/**
 * @magentoAppArea frontend
 */
class HyvaCheckoutLayoutTest extends TestCase
{
    private const BLOCK_NAME = 'yireo_googletagmanager2.hyva_checkout.data-layer.component';

    public function testBlockIsAddedToHyvaCheckout(): void
    {
        $nodes = $this->getBlockNodes(['default', 'hyva_checkout_index_index']);
        $this->assertCount(1, $nodes, 'Data layer block found in Hyvä Checkout layout');
        $blockNode = $nodes[0];

        $this->assertSame('Yireo_GoogleTagManager2HyvaCheckout::data-layer.phtml', (string)$blockNode['template']);
        $this->assertSame('googletagmanager2/settings/enabled', (string)$blockNode['ifconfig']);
        $this->assertSame('yireo_googletagmanager2.pusher-script', (string)$blockNode['after']);

        $arguments = [];
        foreach ($blockNode->xpath('arguments/argument') ?: [] as $argument) {
            $arguments[(string)$argument['name']] = trim((string)$argument, " \f\n\r\t\v\x00");
        }

        $this->assertSame([
            'magewire' => Checkout::class,
            'begin_checkout_event' => BeginCheckout::class,
            'view_model' => DataLayer::class,
        ], $arguments);

        foreach ($arguments as $className) {
            $this->assertTrue(class_exists($className), $className . ' exists');
        }
    }

    public function testBlockIsNotAddedToLumaCheckout(): void
    {
        $this->assertSame([], $this->getBlockNodes(['default', 'checkout_index_index']));
    }

    /**
     * @param string[] $handles
     * @return SimpleXMLElement[]
     */
    private function getBlockNodes(array $handles): array
    {
        $layout = ObjectManager::getInstance()->create(LayoutInterface::class);
        $this->assertInstanceOf(LayoutInterface::class, $layout);
        $layout->getUpdate()->addHandle($handles);
        $layout->getUpdate()->load();

        $xml = $layout->getUpdate()->asSimplexml();
        $nodes = $xml->xpath('//block[@name="' . self::BLOCK_NAME . '"]');

        return is_array($nodes) ? $nodes : [];
    }
}
