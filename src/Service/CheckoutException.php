<?php

namespace App\Service;

/**
 * Thrown when an order can't be placed for a reason the customer should see
 * (unknown product, bad option, empty cart, ...). The message is safe to show.
 */
final class CheckoutException extends \RuntimeException
{
    /**
     * @param list<string> $unavailable product slugs that couldn't be found
     */
    public function __construct(string $message, private readonly array $unavailable = [])
    {
        parent::__construct($message);
    }

    /** @return list<string> */
    public function getUnavailable(): array
    {
        return $this->unavailable;
    }
}