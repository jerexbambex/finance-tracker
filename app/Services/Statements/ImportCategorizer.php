<?php

namespace App\Services\Statements;

use App\Models\Transaction;
use App\Models\User;
use App\Services\CategorySuggester;

/**
 * Picks a category for an imported row that the file didn't categorise.
 *
 * In order: how the user filed the same payee before (their own habits win),
 * the category Claude suggested while reading a PDF statement, then
 * well-known keywords. The same instance is used for a whole import, so the
 * lookups behind each step run once, not once per row.
 */
class ImportCategorizer
{
    public function __construct(
        private CategorySuggester $history,
        private KeywordCategories $keywords,
    ) {}

    /**
     * @return array{category_id: string, source: 'history'|'statement'|'keyword'}|null
     */
    public function suggest(User $user, string $description, string $type, ?string $statementCategory = null): ?array
    {
        if ($match = $this->history->suggest($user, $description, $type)) {
            return ['category_id' => $match['category_id'], 'source' => 'history'];
        }

        // A refund goes back to the spending it came from.
        $categoryType = Transaction::categoryTypeFor($type);

        if ($statementCategory !== null && ($id = $this->keywords->categoryId($user, $statementCategory, $categoryType))) {
            return ['category_id' => $id, 'source' => 'statement'];
        }

        if ($id = $this->keywords->suggest($user, $description, $categoryType)) {
            return ['category_id' => $id, 'source' => 'keyword'];
        }

        return null;
    }
}
