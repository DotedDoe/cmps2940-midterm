<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The contact + shipping details from the checkout form.
 * These are the real validation rules; the HTML "required" attributes
 * in the template are only a convenience for the browser.
 */
final class CheckoutData
{
    public function __construct(
        #[Assert\NotBlank(message: 'Please enter your full name.')]
        #[Assert\Length(max: 120, maxMessage: 'That name is too long.')]
        public readonly string $name = '',

        #[Assert\NotBlank(message: 'Please enter your email address.')]
        #[Assert\Email(message: 'Please enter a valid email address.')]
        #[Assert\Length(max: 180, maxMessage: 'That email is too long.')]
        public readonly string $email = '',

        #[Assert\NotBlank(message: 'Please enter your street address.')]
        #[Assert\Length(max: 255, maxMessage: 'That address is too long.')]
        public readonly string $address = '',

        #[Assert\NotBlank(message: 'Please enter your city.')]
        #[Assert\Length(max: 100, maxMessage: 'That city name is too long.')]
        public readonly string $city = '',

        #[Assert\NotBlank(message: 'Please enter your state.')]
        #[Assert\Regex(pattern: '/^[A-Za-z]{2}$/', message: 'Use the 2-letter state code, like LA.')]
        public readonly string $state = '',

        #[Assert\NotBlank(message: 'Please enter your ZIP code.')]
        #[Assert\Regex(pattern: '/^\d{5}(-\d{4})?$/', message: 'Enter a 5-digit ZIP code (or ZIP+4).')]
        public readonly string $zip = '',
    ) {
    }
}