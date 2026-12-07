<?php

namespace App\Services\Statements;

use App\Models\Category;
use App\Models\User;

/**
 * Last-resort category for an imported transaction, from well-known words in
 * its description ("UBER *TRIP" → Transportation). It gives a first import
 * some categories before the user has any history to learn from.
 *
 * Only for imports: the manual-entry hint says "you used this for…", which a
 * keyword match can't claim. Targets are the app's default category names;
 * if the user has deactivated or never had one, the rule is skipped.
 */
class KeywordCategories
{
    /**
     * Category name => words or phrases, checked in order; the first hit wins.
     * Phrases match whole words in the lower-cased description.
     */
    private const RULES = [
        'expense' => [
            'Taxes' => ['tax', 'vat', 'stamp duty', 'levy'],
            'Debt Payments' => ['loan repayment', 'to credit card', 'card payment', 'mortgage'],
            'Insurance' => ['insurance', 'assurance'],
            'Transportation' => ['uber', 'bolt', 'lyft', 'taxi', 'cab', 'fuel', 'petrol', 'diesel', 'filling station', 'gas station', 'parking', 'toll', 'transit', 'metro', 'airline', 'airways', 'flight'],
            'Food & Dining' => ['restaurant', 'cafe', 'coffee', 'starbucks', 'tim hortons', 'kfc', 'mcdonald', 'mcdonalds', 'burger', 'pizza', 'dominos', 'chicken republic', 'eatery', 'bakery', 'grocery', 'groceries', 'supermarket', 'shoprite', 'spar', 'walmart', 'costco', 'tesco', 'sobeys', 'loblaws'],
            'Entertainment' => ['netflix', 'spotify', 'showmax', 'dstv', 'gotv', 'cinema', 'apple music', 'youtube', 'prime video', 'disney'],
            'Healthcare' => ['pharmacy', 'hospital', 'clinic', 'medical', 'dental', 'dentist'],
            'Housing' => ['rent', 'landlord', 'electricity', 'water bill', 'ikedc', 'ekedc', 'phcn'],
            'Personal Care' => ['salon', 'barber', 'spa', 'gym', 'fitness'],
            'Education' => ['school', 'tuition', 'university', 'college', 'udemy', 'coursera'],
            'Shopping' => ['amazon', 'jumia', 'konga', 'ebay', 'aliexpress', 'temu', 'shein'],
        ],
        'income' => [
            'Salary' => ['salary', 'payroll', 'wages'],
            'Investment Returns' => ['interest', 'dividend', 'dividends'],
        ],
    ];

    /** @var array<string, ?string> */
    private array $ids = [];

    public function suggest(User $user, string $description, string $type): ?string
    {
        $text = ' '.trim(preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower($description))).' ';

        foreach (self::RULES[$type] ?? [] as $name => $phrases) {
            foreach ($phrases as $phrase) {
                if (str_contains($text, " {$phrase} ") && ($id = $this->categoryId($user, $name, $type))) {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * An existing active category by name, the user's own before the default.
     * Never creates one.
     */
    public function categoryId(User $user, string $name, string $type): ?string
    {
        $key = $user->id.'|'.$type.'|'.mb_strtolower($name);

        if (! array_key_exists($key, $this->ids)) {
            $this->ids[$key] = Category::where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'))
                ->where('type', $type)
                ->where('is_active', true)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orderByRaw('user_id IS NULL')
                ->value('id');
        }

        return $this->ids[$key];
    }
}
