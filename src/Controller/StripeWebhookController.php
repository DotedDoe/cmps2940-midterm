<?php

namespace App\Controller;

use App\Entity\Order;
use App\Service\StripePayments;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\Exception\SignatureVerificationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe calls this URL by itself (it isn't a browser, so no login or CSRF token).
 * Security comes from verifying Stripe's signature on every request.
 */
final class StripeWebhookController extends AbstractController
{
    #[Route('/stripe/webhook', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request, StripePayments $stripe, EntityManagerInterface $em): Response
    {
        if (!$stripe->isEnabled() || !$stripe->hasWebhookSecret()) {
            return new Response('Webhook not configured.', Response::HTTP_NOT_FOUND);
        }

        // Must be the raw body: verifying the signature fails if it is re-encoded.
        $payload = $request->getContent();
        $signature = (string) $request->headers->get('Stripe-Signature', '');

        try {
            $event = $stripe->constructEvent($payload, $signature);
        } catch (\UnexpectedValueException | SignatureVerificationException) {
            return new Response('Invalid request.', Response::HTTP_BAD_REQUEST);
        }

        switch ($event->type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                $session = $event->data->object;
                $order = $this->findOrder($em, (string) $session->id);
                if ($order !== null) {
                    $stripe->markPaidFromSession($order, $session);
                }
                break;

            case 'checkout.session.expired':
            case 'checkout.session.async_payment_failed':
                $session = $event->data->object;
                $order = $this->findOrder($em, (string) $session->id);
                if ($order !== null) {
                    $stripe->markExpired($order);
                }
                break;
        }

        // Always answer 200 for events we received, so Stripe doesn't keep retrying.
        return new Response('ok');
    }

    private function findOrder(EntityManagerInterface $em, string $sessionId): ?Order
    {
        return $em->getRepository(Order::class)->findOneBy(['stripeSessionId' => $sessionId]);
    }
}