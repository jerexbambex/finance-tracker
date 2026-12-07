<?php

namespace App\Ai\Tools;

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;

/**
 * Base for the assistant's tools. Each is built for one user (the person
 * chatting) and only ever reads or writes that user's records; ids the model
 * passes in are checked against them, never trusted.
 */
abstract class FinanceTool implements Tool
{
    public function __construct(protected User $user) {}

    protected function json(mixed $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    protected function ownedAccount(?string $id): ?Account
    {
        return $id ? Account::where('user_id', $this->user->id)->whereKey($id)->first() : null;
    }

    /** The user's own categories plus the app's shared defaults. */
    protected function categories(): Builder
    {
        return Category::query()->where(fn ($q) => $q->where('user_id', $this->user->id)->orWhereNull('user_id'));
    }

    protected function usableCategory(?string $id): ?Category
    {
        return $id ? $this->categories()->whereKey($id)->first() : null;
    }

    protected function today(): string
    {
        return now($this->user->timezone ?: config('app.timezone'))->toDateString();
    }
}
