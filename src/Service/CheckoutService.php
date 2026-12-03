<?php

namespace App\Service;

use App\Dto\CheckoutData;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\PaymentStatus;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Turns the browser's cart into a saved Order.
 *
 * The browser only tells us WHAT was picked (product slug, quantity, option ids).
 * Every price is looked up here from the database, so a customer can't change
 * what they pay by editing localStorage or the request.
 */
final class CheckoutService
{
    private const MAX_LINES = 50;
    private const MAX_QTY_PER_LINE = 50;

    // Flip to true once your products have real stock numbers. The catalog
    // import command doesn't set stock, so every product is currently 0 and
    // turning this on now would reject every order.
    // (If you turn it on, also give stock back when an order expires.)
    private const ENFORCE_STOCK = false;

    public function __construct(
        private readonly ProductRepository $products,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @param array<mixed> $lines raw cart lines from the browser:
     *                            [['productId' => 'slug', 'qty' => 2, 'optionIds' => ['sprinkles']], ...]
     * @param PaymentStatus $paymentStatus Demo when Stripe is off, Pending when the
     *                                     customer is about to be sent to Stripe
     *
     * @throws CheckoutException when the cart can't be turned into an order
     */
    public function placeOrder(
        User $customer,
        CheckoutData $contact,
        array $lines,
        PaymentStatus $paymentStatus = PaymentStatus::Demo,
    ): Order {
        $requested = $this->normalizeLines($lines);

        $slugs = array_values(array_unique(array_column($requested, 'slug')));
        $found = [];
        foreach ($this->products->findBy(['slug' => $slugs]) as $product) {
            $found[$product->getSlug()] = $product;
        }

        $missing = array_values(array_diff($slugs, array_keys($found)));
        if ($missing !== []) {
            throw new CheckoutException('Some items in your cart can\'t be ordered online yet.', $missing);
        }

        return $this->em->wrapInTransaction(function () use ($customer, $contact, $requested, $found, $paymentStatus): Order {
            $order = new Order();
            $order
                ->setCustomer($customer)
                ->setPaymentStatus($paymentStatus)
                ->setContactName($contact->name)
                ->setContactEmail($contact->email)
                ->setShipAddress($contact->address)
                ->setShipCity($contact->city)
                ->setShipState(strtoupper($contact->state))
                ->setShipZip($contact->zip);

            $totalCents = 0;
            $qtyBySlug = [];

            foreach ($requested as $line) {
                $product = $found[$line['slug']];
                $options = $this->resolveOptions($product, $line['optionIds']);

                $unitCents = $this->toCents($product->getPrice());
                foreach ($options as $option) {
                    $unitCents += $this->toCents((string) $option['priceAdd']);
                }

                $item = (new OrderItem())
                    ->setProduct($product)
                    ->setProductName($product->getName())
                    ->setUnitPrice($this->fromCents($unitCents))
                    ->setQuantity($line['qty'])
                    ->setSelectedOptions($options);

                $order->addItem($item);

                $totalCents += $unitCents * $line['qty'];
                $qtyBySlug[$line['slug']] = ($qtyBySlug[$line['slug']] ?? 0) + $line['qty'];
            }

            if (self::ENFORCE_STOCK) {
                foreach ($qtyBySlug as $slug => $qty) {
                    $product = $found[$slug];
                    if ($product->getStock() < $qty) {
                        throw new CheckoutException(sprintf(
                            'Sorry, we only have %d of %s left.',
                            $product->getStock(),
                            $product->getName()
                        ));
                    }
                    $product->setStock($product->getStock() - $qty);
                }
            }

            $order->setTotal($this->fromCents($totalCents));

            $this->em->persist($order);
            $this->em->flush();

            return $order;
        });
    }

    /**
     * Checks the shape of the cart data from the browser.
     *
     * @param array<mixed> $lines
     *
     * @return list<array{slug: string, qty: int, optionIds: list<string>}>
     */
    private function normalizeLines(array $lines): array
    {
        if ($lines === []) {
            throw new CheckoutException('Your cart is empty.');
        }
        if (count($lines) > self::MAX_LINES) {
            throw new CheckoutException('Your cart has too many different items. Please remove a few and try again.');
        }

        $normalized = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw new CheckoutException('Something is wrong with your cart. Please refresh the page and try again.');
            }

            $slug = $line['productId'] ?? null;
            $qty = $line['qty'] ?? null;
            $optionIds = $line['optionIds'] ?? [];

            if (!is_string($slug) || $slug === ''
                || !is_int($qty) || $qty < 1 || $qty > self::MAX_QTY_PER_LINE
                || !is_array($optionIds)
            ) {
                throw new CheckoutException(sprintf(
                    'Each item needs a quantity between 1 and %d. Please check your cart.',
                    self::MAX_QTY_PER_LINE
                ));
            }

            $ids = [];
            foreach ($optionIds as $optionId) {
                if (!is_string($optionId)) {
                    throw new CheckoutException('Something is wrong with your cart. Please refresh the page and try again.');
                }
                $ids[$optionId] = $optionId; // de-duplicates
            }

            $normalized[] = ['slug' => $slug, 'qty' => $qty, 'optionIds' => array_values($ids)];
        }

        return $normalized;
    }

    /**
     * Matches the chosen option ids against what the product actually offers,
     * and returns the option details (name + price) from the database.
     *
     * @param list<string> $optionIds
     *
     * @return list<array{id: string, name: string, priceAdd: float}>
     */
    private function resolveOptions(Product $product, array $optionIds): array
    {
        if ($optionIds === []) {
            return [];
        }

        $allowed = [];
        foreach (($product->getCustomizable()['options'] ?? []) as $option) {
            if (isset($option['id'])) {
                $allowed[(string) $option['id']] = $option;
            }
        }

        $chosen = [];
        foreach ($optionIds as $id) {
            if (!isset($allowed[$id])) {
                throw new CheckoutException(sprintf(
                    'One of the options you picked for %s isn\'t available. Please re-add it to your cart.',
                    $product->getName()
                ));
            }
            $chosen[] = [
                'id' => (string) $allowed[$id]['id'],
                'name' => (string) ($allowed[$id]['name'] ?? $id),
                'priceAdd' => (float) ($allowed[$id]['priceAdd'] ?? 0),
            ];
        }

        return $chosen;
    }

    // Money is added up in whole cents so floating-point rounding can't creep in.
    private function toCents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}