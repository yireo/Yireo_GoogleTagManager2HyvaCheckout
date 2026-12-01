<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\MageWire;

use Magewirephp\Magewire\Attributes\On;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Features\SupportMagewireBackwardsCompatibility\HandleBackwardsCompatibility;
use Yireo\GoogleTagManager2HyvaCheckout\DataLayer\CheckoutEventPusher;

/**
 * Native Magewire 3 component: runs without the Hyvä Checkout v1bc layer.
 *
 * Its listeners can also be called directly from the browser, so they never trust the payload, only push for an
 * existing quote and skip an event that equals the previous push of the same event.
 */
#[HandleBackwardsCompatibility(enabled: false)]
class Checkout extends Component
{
    public const SESSION_KEY_PREFIX = CheckoutEventPusher::SESSION_KEY_PREFIX;

    public function __construct(
        private readonly CheckoutEventPusher $checkoutEventPusher
    ) {
    }

    /**
     * Every (re)load of the checkout starts with a clean slate, so a selection made before is pushed again.
     */
    public function mount(): void
    {
        $this->checkoutEventPusher->reset();
    }

    /**
     * Hyvä Checkout passes the selection as named arguments (method, carrier, code);
     * the data layer reads it from the quote instead, so the payload is unused.
     */
    #[On('shipping_method_selected')]
    public function triggerShippingMethod(mixed ...$payload): void
    {
        $this->skipRender();
        $this->pushEvent($this->checkoutEventPusher->getAddShippingInfoEvent());
    }

    #[On('payment_method_selected')]
    public function triggerPaymentMethod(mixed ...$payload): void
    {
        $this->skipRender();
        $this->pushEvent($this->checkoutEventPusher->getAddPaymentInfoEvent());
    }

    /**
     * Passed as one positional param: spreading it would bind its "event" key to
     * dispatch()'s own $event argument. The browser receives it as detail[0].
     *
     * @param array<string, mixed> $event
     */
    private function pushEvent(array $event): void
    {
        if ($this->checkoutEventPusher->shouldPush($event)) {
            $this->dispatch('ga:trigger-event', $event);
        }
    }
}
