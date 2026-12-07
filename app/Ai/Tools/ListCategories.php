<?php

namespace App\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class ListCategories extends FinanceTool
{
    public function description(): string
    {
        return 'List the categories the user can file transactions and budgets under, with their ids.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(['income', 'expense'])->description('Only this kind of category.'),
        ];
    }

    public function handle(Request $request): string
    {
        $categories = $this->categories()
            ->where('is_active', true)
            ->when($request['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->orderBy('type')->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->unique(fn ($c) => $c->type.'|'.$c->name)
            ->values();

        return $this->json(['categories' => $categories]);
    }
}
