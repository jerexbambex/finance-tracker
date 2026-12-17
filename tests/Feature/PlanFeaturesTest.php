<?php

use App\Models\Plan;

test('plan cards list the limits from the limit columns after the admin lines', function () {
    $plan = new Plan([
        'features' => ['Everything in Free'],
        'pdf_reads_per_month' => 15,
        'max_pages_per_statement' => 20,
        'chat_messages_per_month' => 1000,
        'receipt_scans_per_month' => 100,
    ]);

    expect($plan->displayFeatures())->toBe([
        'Everything in Free',
        '15 PDF statements a month',
        'Statements up to 20 pages',
        '1,000 assistant messages a month',
        '100 receipt scans a month',
    ]);
});

test('a null limit reads as unlimited and a zero limit is left out', function () {
    expect((new Plan(['pdf_reads_per_month' => null, 'max_pages_per_statement' => null, 'chat_messages_per_month' => 1, 'receipt_scans_per_month' => null]))->displayFeatures())
        ->toBe(['Unlimited PDF statements', 'Statements of any length', '1 assistant message a month', 'Unlimited receipt scans']);

    expect((new Plan(['pdf_reads_per_month' => 0, 'max_pages_per_statement' => 10, 'chat_messages_per_month' => 0, 'receipt_scans_per_month' => 0]))->displayFeatures())
        ->toBe([]);
});

test('changing a limit changes the card, with no typed copy left behind', function () {
    $free = Plan::where('slug', 'free')->firstOrFail();
    $free->update(['chat_messages_per_month' => 45]);

    $features = $free->fresh()->displayFeatures();

    expect($features)->toContain('45 assistant messages a month')
        ->and(collect($features)->filter(fn ($line) => str_contains($line, 'assistant messages'))->count())->toBe(1);
});
