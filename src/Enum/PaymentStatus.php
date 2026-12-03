<?php

namespace App\Enum;

/**
 * Where an order stands on payment. This is separate from OrderStatus
 * (pending/preparing/fulfilled), which is the bakery's kitchen workflow.
 */
enum PaymentStatus: string
{
    /** Stripe isn't configured: the order was placed with no payment (demo mode). */
    case Demo = 'demo';

    /** Sent to Stripe; waiting for the customer to pay. */
    case Pending = 'pending';

    case Paid = 'paid';

    /** The customer never finished paying and the Stripe session timed out. */
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Demo => 'Demo (no payment)',
            self::Pending => 'Awaiting payment',
            self::Paid => 'Paid',
            self::Expired => 'Not completed',
        };
    }

    /** True when the order is real and the kitchen should see it. */
    public function isPlaced(): bool
    {
        return $this === self::Paid || $this === self::Demo;
    }
}