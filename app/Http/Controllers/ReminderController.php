<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesOwnership;
use App\Models\Category;
use App\Models\Reminder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReminderController extends Controller
{
    use AuthorizesRequests, ScopesOwnership;

    public function index()
    {
        $today = auth()->user()->localToday();

        $reminders = auth()->user()->reminders()
            ->with('category')
            ->orderBy('due_date')
            ->get()
            ->groupBy(function ($reminder) use ($today) {
                if ($reminder->isOverdue($today)) {
                    return 'overdue';
                }
                if ($reminder->isDueToday($today)) {
                    return 'today';
                }
                if ($reminder->isDueSoon($today)) {
                    return 'soon';
                }
                if ($reminder->is_completed) {
                    return 'completed';
                }

                return 'upcoming';
            });

        return Inertia::render('reminders/Index', [
            'reminders' => $reminders,
        ]);
    }

    public function create()
    {
        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })->where('is_active', true)->get();

        return Inertia::render('reminders/Create', [
            'categories' => $categories,
        ]);
    }

    public function edit(Reminder $reminder)
    {
        $this->authorize('update', $reminder);

        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })->where('is_active', true)->get();

        return Inertia::render('reminders/Edit', [
            'reminder' => $reminder,
            'categories' => $categories,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => ['nullable', $this->ownedCategoryExists()],
            'amount' => 'nullable|numeric|min:0',
            'due_date' => 'required|date',
            'is_recurring' => 'boolean',
            'frequency' => 'nullable|required_if:is_recurring,true|in:monthly,yearly',
        ]);

        auth()->user()->reminders()->create($validated);

        return redirect()->route('reminders.index');
    }

    public function update(Request $request, Reminder $reminder)
    {
        $this->authorize('update', $reminder);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => ['nullable', $this->ownedCategoryExists()],
            'amount' => 'nullable|numeric|min:0',
            'due_date' => 'required|date',
            'is_recurring' => 'boolean',
            'frequency' => 'nullable|required_if:is_recurring,true|in:monthly,yearly',
        ]);

        $reminder->update($validated);

        return redirect()->route('reminders.index');
    }

    public function destroy(Reminder $reminder)
    {
        $this->authorize('delete', $reminder);

        $reminder->delete();

        return redirect()->route('reminders.index');
    }

    public function complete(Reminder $reminder)
    {
        $this->authorize('update', $reminder);

        $reminder->update([
            'is_completed' => true,
            'completed_at' => now(),
        ]);

        // If recurring, create next reminder
        if ($reminder->is_recurring && $reminder->frequency) {
            auth()->user()->reminders()->create([
                'title' => $reminder->title,
                'description' => $reminder->description,
                'category_id' => $reminder->category_id,
                'amount' => $reminder->amount,
                // On the anchor day, clamped to the month's length: a reminder
                // on the 31st goes Jan 31, Feb 28, Mar 31.
                'due_date' => $reminder->nextDueDate(),
                'anchor_day' => $reminder->anchor_day ?? $reminder->due_date->day,
                'is_recurring' => true,
                'frequency' => $reminder->frequency,
            ]);
        }

        return back();
    }
}
