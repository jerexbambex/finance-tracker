<?php

use App\Models\User;

test('reminders are grouped by whole days', function () {
    $this->travelTo('2026-12-04 15:30:00');
    $user = User::factory()->create();

    foreach ([
        'Late' => '2026-12-03',
        'Today' => '2026-12-04',
        'This week' => '2026-12-11',
        'Next month' => '2027-01-04',
    ] as $title => $date) {
        $user->reminders()->create(['title' => $title, 'due_date' => $date, 'is_recurring' => false]);
    }
    $user->reminders()->create(['title' => 'Paid', 'due_date' => '2026-12-20', 'is_recurring' => false, 'is_completed' => true]);

    $this->actingAs($user)->get('/reminders')
        ->assertInertia(fn ($page) => $page
            ->where('reminders.overdue.0.title', 'Late')
            ->has('reminders.overdue', 1)
            ->where('reminders.today.0.title', 'Today')
            ->where('reminders.soon.0.title', 'This week')
            ->has('reminders.soon', 1)
            ->where('reminders.upcoming.0.title', 'Next month')
            ->where('reminders.completed.0.title', 'Paid')
        );
});
