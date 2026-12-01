<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\DataLayer;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Yireo\GoogleTagManager2\DataLayer\Event\AddPaymentInfo;
use Yireo\GoogleTagManager2\DataLayer\Event\AddShippingInfo;

/**
 * Builds the checkout events from the session quote and remembers the last push of each event, so that the same
 * event is not pushed twice, no matter whether it is pushed on page load or by a Magewire listener.
 */
class CheckoutEventPusher
{
    public const SESSION_KEY_PREFIX = 'yireo_gtm2_hyva_checkout_last_';
    private const EVENT_NAMES = ['add_shipping_info', 'add_payment_info'];

    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly AddShippingInfo $addShippingInfo,
        private readonly AddPaymentInfo $addPaymentInfo
    ) {
    }

    public function reset(): void
    {
        foreach (self::EVENT_NAMES as $eventName) {
            $this->checkoutSession->unsetData(self::SESSION_KEY_PREFIX . $eventName);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getAddShippingInfoEvent(): array
    {
        if ($this->getQuote() === null) {
            return [];
        }

        try {
            return $this->addShippingInfo->get();
        } catch (LocalizedException $exception) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getAddPaymentInfoEvent(): array
    {
        $quote = $this->getQuote();
        if ($quote === null) {
            return [];
        }

        try {
            $paymentMethod = (string)$quote->getPayment()->getMethod();
            if ($paymentMethod === '') {
                return [];
            }

            $this->addPaymentInfo->setCartId((int)$quote->getId());
            $this->addPaymentInfo->setPaymentMethod($paymentMethod);

            return $this->addPaymentInfo->get();
        } catch (LocalizedException $exception) {
            return [];
        }
    }

    /**
     * Returns false for an empty event or an event that equals the previous push of the same event
     *
     * @param array<string, mixed> $event
     */
    public function shouldPush(array $event): bool
    {
        if ($event === []) {
            return false;
        }

        $sessionKey = self::SESSION_KEY_PREFIX . (string)($event['event'] ?? '');
        $hash = hash('sha256', (string)json_encode($event));
        if ($this->checkoutSession->getData($sessionKey) === $hash) {
            return false;
        }

        $this->checkoutSession->setData($sessionKey, $hash);

        return true;
    }

    private function getQuote(): ?Quote
    {
        if ((int)$this->checkoutSession->getQuoteId() === 0) {
            return null;
        }

        try {
            $quote = $this->checkoutSession->getQuote();
        } catch (LocalizedException $exception) {
            return null;
        }

        return (int)$quote->getId() > 0 ? $quote : null;
    }
}
