<?php

namespace App\Service;

use App\Entity\Order;
use App\Enum\PaymentStatus;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\Event;
use Stripe\StripeClient;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Everything that talks to Stripe lives here.
 *
 * Safe by default: with no STRIPE_SECRET_KEY, isEnabled() is false and the
 * checkout works as the demo version (no payment taken).
 */
final class StripePayments
{
    // Live keys (sk_live_...) are refused on purpose, so nothing can charge
    // a real card by accident. Set this to true only when you are ready to launch.
    private const ALLOW_LIVE_KEYS = false;

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(default::STRIPE_SECRET_KEY)%')]
        private readonly ?string $secretKey = null,
        #[Autowire('%env(default::STRIPE_WEBHOOK_SECRET)%')]
        private readonly ?string $webhookSecret = null,
    ) {
    }

    public function isEnabled(): bool
    {
        $key = trim((string) $this->secretKey);
        if ($key === '') {
            return false;
        }

        if (!self::ALLOW_LIVE_KEYS && !str_contains($key, '_test_')) {
            return false; // anything that isn't a test key is ignored
        }

        return str_starts_with($key, 'sk_') || str_starts_with($key, 'rk_');
    }

    public function hasWebhookSecret(): bool
    {
        return trim((string) $this->webhookSecret) !== '';
    }

    /**
     * Creates a Stripe-hosted payment page for the order and returns its URL.
     * Prices come from the saved OrderItems (which the server calculated).
     */
    public function createCheckoutSession(Order $order, string $successUrl, string $cancelUrl): string
    {
        $lines = [];
        foreach ($order->getItems() as $item) {
            $productData = ['name' => $item->getProductName() !== '' ? $item->getProductName() : 'Item'];

            $optionNames = [];
            foreach ($item->getSelectedOptions() as $option) {
                if (isset($option['name']) && is_string($option['name']) && $option['name'] !== '') {
                    $optionNames[] = $option['name'];
                }
            }
            if ($optionNames !== []) {
                $productData['description'] = implode(', ', $optionNames);
            }

            $lines[] = [
                'price_data' => [
                    'currency' => 'usd',
                    'product_data' => $productData,
                    'unit_amount' => $this->toCents($item->getUnitPrice()),
                ],
                'quantity' => $item->getQuantity(),
            ];
        }

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => $lines,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $order->getId(),
            'customer_email' => $order->getContactEmail(),
            'metadata' => ['order_id' => (string) $order->getId()],
        ]);

        $order->setStripeSessionId($session->id);
        $order->setPaymentStatus(PaymentStatus::Pending);
        $this->em->flush();

        return (string) $session->url;
    }

    /**
     * Asks Stripe directly whether this order's session was paid, and updates the
     * order if so. This is a backup for the webhook (and lets you test locally
     * without the Stripe CLI), because it uses Stripe's answer, not the URL.
     */
    public function reconcile(Order $order): void
    {
        $sessionId = $order->getStripeSessionId();
        if ($sessionId === null || $order->getPaymentStatus() !== PaymentStatus::Pending) {
            return;
        }

        $session = $this->client()->checkout->sessions->retrieve($sessionId);
        $this->markPaidFromSession($order, $session);
    }

    /**
     * Marks the order paid only if Stripe says the session is paid AND the amount
     * matches what we calculated. Safe to call more than once.
     *
     * @param object $session a Stripe Checkout Session
     */
    public function markPaidFromSession(Order $order, object $session): bool
    {
        if ($order->getPaymentStatus() === PaymentStatus::Paid) {
            return true;
        }

        if (($session->payment_status ?? null) !== 'paid') {
            return false;
        }

        if ((int) ($session->amount_total ?? -1) !== $this->toCents($order->getTotal())) {
            return false; // amounts don't match: leave it for a human to look at
        }

        $order->setPaymentStatus(PaymentStatus::Paid);
        $order->setPaidAt(new \DateTimeImmutable());
        $this->em->flush();

        return true;
    }

    public function markExpired(Order $order): void
    {
        if ($order->getPaymentStatus() === PaymentStatus::Pending) {
            $order->setPaymentStatus(PaymentStatus::Expired);
            $this->em->flush();
        }
    }

    /**
     * Verifies the Stripe-Signature header and returns the event.
     *
     * @throws \UnexpectedValueException                       when the body isn't valid
     * @throws \Stripe\Exception\SignatureVerificationException when the signature is wrong
     */
    public function constructEvent(string $payload, string $signatureHeader): Event
    {
        return Webhook::constructEvent($payload, $signatureHeader, trim((string) $this->webhookSecret));
    }

    private function client(): StripeClient
    {
        return new StripeClient(trim((string) $this->secretKey));
    }

    private function toCents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}