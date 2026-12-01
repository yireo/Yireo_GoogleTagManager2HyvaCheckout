<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Yireo\GoogleTagManager2\DataLayer\Event\BeginCheckout;
use Yireo\GoogleTagManager2HyvaCheckout\DataLayer\CheckoutEventPusher;

class DataLayer implements ArgumentInterface
{
    public function __construct(
        private readonly BeginCheckout $beginCheckout,
        private readonly CheckoutEventPusher $checkoutEventPusher
    ) {
    }

    /**
     * Methods that are already set on the quote when the checkout loads (for instance by the Hyvä Checkout
     * auto-selection) never trigger a Magewire listener, so their events are pushed on page load instead.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getInitialEvents(): array
    {
        $events = [$this->beginCheckout->get()];
        $preselectedEvents = [
            $this->checkoutEventPusher->getAddShippingInfoEvent(),
            $this->checkoutEventPusher->getAddPaymentInfoEvent(),
        ];

        foreach ($preselectedEvents as $event) {
            if ($this->checkoutEventPusher->shouldPush($event)) {
                $events[] = $event;
            }
        }

        return $events;
    }
}
