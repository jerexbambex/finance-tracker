<?php

namespace App\Support;

/**
 * The icons a category can have, stored as these keys. They are the Margin
 * app's own drawings (24 grid, 1.5 stroke); the web draws them from
 * resources/js/components/category-icons.tsx, which has the same keys.
 */
class CategoryIcons
{
    /** @var list<string> */
    public const KEYS = [
        'baby',
        'bank',
        'bitcoin',
        'bolt',
        'book',
        'book-open',
        'books',
        'box',
        'briefcase',
        'bus',
        'camera',
        'car',
        'card',
        'cart',
        'cash',
        'chart-bar',
        'church',
        'coffee',
        'dice',
        'dining',
        'dress',
        'dumbbell',
        'elderly',
        'face',
        'family',
        'film',
        'flame',
        'fuel-pump',
        'gamepad',
        'generator',
        'gift',
        'globe',
        'graduation-cap',
        'hanger',
        'headphones',
        'heart-hand',
        'home',
        'hospital',
        'id-card',
        'laptop',
        'laundry-basket',
        'lifebuoy',
        'lipstick',
        'medical-bag',
        'megaphone',
        'money-bag',
        'money-send',
        'mosque',
        'motorbike',
        'music',
        'office',
        'parking',
        'party',
        'paw',
        'phone',
        'piggy-bank',
        'pill',
        'plane',
        'receipt',
        'scissors',
        'shapes',
        'shield',
        'shield-plus',
        'shirt',
        'shopping-bag',
        'smartphone',
        'spa',
        'streaming',
        'tag',
        'tools',
        'trending-up',
        'truck',
        'tv',
        'users',
        'washing-machine',
        'water-drop',
        'wifi',
        'wine',
        'wrench',
    ];

    /**
     * For a select: key => label ("fuel-pump" => "Fuel pump").
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::KEYS)
            ->mapWithKeys(fn (string $key) => [$key => ucfirst(str_replace('-', ' ', $key))])
            ->all();
    }
}
