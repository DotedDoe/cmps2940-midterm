<?php

namespace App\Controller;

use App\Dto\CheckoutData;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\PaymentStatus;
use App\Service\CheckoutException;
use App\Service\CheckoutService;
use App\Service\StripePayments;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[IsGranted('ROLE_USER')]
final class CheckoutController extends AbstractController
{
    // Replaces the old 'checkout' route that lived in HomeController.
    #[Route('/checkout', name: 'checkout', methods: ['GET'])]
    public function index(Request $request, StripePayments $stripe): Response
    {
        return $this->render('checkout/index.html.twig', [
            'stripe_enabled' => $stripe->isEnabled(),
            'canceled' => $request->query->getBoolean('canceled'),
        ]);
    }

    #[Route('/checkout/place', name: 'checkout_place', methods: ['POST'])]
    public function place(
        Request $request,
        ValidatorInterface $validator,
        CheckoutService $checkout,
        StripePayments $stripe,
        EntityManagerInterface $em,
        LoggerInterface $logger,
    ): JsonResponse {
        // The token is created in the checkout template with csrf_token('checkout')
        // and sent by checkout.js in the X-CSRF-Token header.
        if (!$this->isCsrfTokenValid('checkout', (string) $request->headers->get('X-CSRF-Token', ''))) {
            return $this->json(
                ['error' => 'Your session expired. Please refresh the page and try again.'],
                Response::HTTP_FORBIDDEN
            );
        }

        try {
            $data = json_decode($request->getContent(), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json(['error' => 'That request couldn\'t be read.'], Response::HTTP_BAD_REQUEST);
        }
        if (!is_array($data)) {
            return $this->json(['error' => 'That request couldn\'t be read.'], Response::HTTP_BAD_REQUEST);
        }

        $contact = new CheckoutData(
            name: $this->text($data, 'name'),
            email: $this->text($data, 'email'),
            address: $this->text($data, 'address'),
            city: $this->text($data, 'city'),
            state: $this->text($data, 'state'),
            zip: $this->text($data, 'zip'),
        );

        $violations = $validator->validate($contact);
        if (count($violations) > 0) {
            $fields = [];
            foreach ($violations as $violation) {
                // Keep the first message per field
                $fields[$violation->getPropertyPath()] ??= $violation->getMessage();
            }

            return $this->json(
                ['error' => 'Please fix the highlighted fields.', 'fields' => $fields],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $useStripe = $stripe->isEnabled();

        try {
            $order = $checkout->placeOrder(
                $user,
                $contact,
                is_array($data['items'] ?? null) ? $data['items'] : [],
                $useStripe ? PaymentStatus::Pending : PaymentStatus::Demo,
            );
        } catch (CheckoutException $e) {
            return $this->json(
                ['error' => $e->getMessage(), 'unavailable' => $e->getUnavailable()],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $confirmationUrl = $this->generateUrl(
            'order_confirmation',
            ['id' => $order->getId(), 'placed' => 1],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        // Stripe is off: demo order, straight to the confirmation page.
        if (!$useStripe) {
            return $this->json(['orderId' => $order->getId(), 'redirect' => $confirmationUrl], Response::HTTP_CREATED);
        }

        // Stripe is on: create the hosted payment page and send the customer there.
        try {
            $paymentUrl = $stripe->createCheckoutSession(
                $order,
                $confirmationUrl,
                $this->generateUrl('checkout', ['canceled' => 1], UrlGeneratorInterface::ABSOLUTE_URL),
            );
        } catch (\Throwable $e) {
            // Stripe couldn't be reached or rejected the request. Close the order
            // so it never shows up as a real one, and let the customer retry.
            $logger->error('Could not create Stripe Checkout Session', ['exception' => $e, 'order' => $order->getId()]);
            $order->setPaymentStatus(PaymentStatus::Expired);
            $em->flush();

            return $this->json(
                ['error' => 'We couldn\'t start the payment. Nothing was charged. Please try again in a moment.'],
                Response::HTTP_BAD_GATEWAY
            );
        }

        return $this->json(['orderId' => $order->getId(), 'redirect' => $paymentUrl], Response::HTTP_CREATED);
    }

    #[Route('/orders/{id}/confirmation', name: 'order_confirmation', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function confirmation(Order $order, Request $request, StripePayments $stripe, LoggerInterface $logger): Response
    {
        // Customers can only see their own orders
        if ($order->getCustomer() !== $this->getUser()) {
            throw $this->createNotFoundException();
        }

        // Coming back from Stripe: ask Stripe whether it was paid. This is a backup
        // for the webhook, and it uses Stripe's answer, not anything in the URL.
        if ($order->getPaymentStatus() === PaymentStatus::Pending && $stripe->isEnabled()) {
            try {
                $stripe->reconcile($order);
            } catch (\Throwable $e) {
                $logger->warning('Could not check payment with Stripe', ['exception' => $e, 'order' => $order->getId()]);
            }
        }

        return $this->render('checkout/confirmation.html.twig', [
            'order' => $order,
            // Only true right after checkout; used to empty the cart exactly once.
            'placed' => $request->query->getBoolean('placed'),
        ]);
    }

    /** @param array<mixed> $data */
    private function text(array $data, string $key): string
    {
        return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : '';
    }
}