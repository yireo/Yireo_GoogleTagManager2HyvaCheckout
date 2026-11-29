<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Integration\Stub;

use Yireo\GoogleTagManager2HyvaCheckout\MageWire\Checkout;

class CheckoutComponentSpy extends Checkout
{
    /**
     * @var array<int, array<int|string, mixed>>
     */
    public array $dispatched = [];

    /**
     * @param string $event
     * @param mixed ...$params
     * @return null
     */
    public function dispatch($event, ...$params)
    {
        $this->dispatched[] = [$event, ...$params];
        return null;
    }

    /**
     * @param mixed $html
     * @return void
     */
    public function skipRender($html = null): void
    {
    }
}
