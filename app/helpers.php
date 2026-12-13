<?php

if (! function_exists('format_currency')) {
    function format_currency($amount, $currency = 'USD')
    {
        $symbols = [
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'JPY' => '¥',
            'CAD' => 'C$',
            'AUD' => 'A$',
            'CHF' => 'CHF',
            'CNY' => '¥',
            'INR' => '₹',
            'NGN' => '₦',
            'SAR' => 'SAR',
            'AED' => 'AED',
            'ZAR' => 'R',
        ];

        $symbol = $symbols[$currency] ?? $currency.' ';

        return $symbol.number_format($amount, 2);
    }
}

if (! function_exists('get_currencies')) {
    function get_currencies()
    {
        return [
            'USD' => 'US Dollar ($)',
            'EUR' => 'Euro (€)',
            'GBP' => 'British Pound (£)',
            'JPY' => 'Japanese Yen (¥)',
            'CAD' => 'Canadian Dollar (C$)',
            'AUD' => 'Australian Dollar (A$)',
            'CHF' => 'Swiss Franc (CHF)',
            'CNY' => 'Chinese Yuan (¥)',
            'INR' => 'Indian Rupee (₹)',
            'NGN' => 'Nigerian Naira (₦)',
            'SAR' => 'Saudi Riyal (SAR)',
            'AED' => 'UAE Dirham (AED)',
            'ZAR' => 'South African Rand (R)',
        ];
    }
}
