<?php

namespace App\Enum;

// Moved from src/Form/OrderStatus.php. The namespace is App\Enum, so PSR-4
// autoloading expects the file at src/Enum/OrderStatus.php.
enum OrderStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Fulfilled = 'fulfilled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Pending => self::Preparing,
            self::Preparing => self::Fulfilled,
            self::Fulfilled => null,
        };
    }
}