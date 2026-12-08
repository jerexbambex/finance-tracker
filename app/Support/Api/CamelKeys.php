<?php

namespace App\Support\Api;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;

/**
 * Turns snake_case keys into camelCase for the mobile API, at every depth.
 * Only keys with an underscore change, so maps keyed by currency code
 * ("NGN", "USD") or by date stay as they are.
 */
final class CamelKeys
{
    public static function apply(mixed $value): mixed
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        if (! is_array($value)) {
            return $value;
        }

        $result = [];
        foreach ($value as $key => $item) {
            $result[is_string($key) && str_contains($key, '_') ? Str::camel($key) : $key] = self::apply($item);
        }

        return $result;
    }
}
