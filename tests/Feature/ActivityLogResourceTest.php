<?php

use App\Filament\Resources\ActivityLogs\Pages\ListActivities;
use App\Models\Category;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('super_admin', 'web');
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $this->actingAs($admin);
});

it('renders the activity log before any filter has been applied', function () {
    $this->get('/admin/activity-logs')->assertOk();
});

it('filters the activity log by old and new attribute values', function () {
    $matching = activity()->withChanges(['old' => ['name' => 'Rent'], 'attributes' => ['name' => 'Housing']])->log('updated');
    $other = activity()->withChanges(['old' => ['name' => 'Fuel'], 'attributes' => ['name' => 'Transport']])->log('updated');

    Livewire::test(ListActivities::class)
        ->filterTable('old_values', ['value' => 'Rent'])
        ->assertCanSeeTableRecords([$matching])
        ->assertCanNotSeeTableRecords([$other]);

    Livewire::test(ListActivities::class)
        ->filterTable('new_values', ['value' => 'Transport'])
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$matching]);
});

it('shows an activity with its properties and tracked changes', function () {
    $activity = activity('Resource')
        ->withProperties(['ip' => '127.0.0.1'])
        ->withChanges(['old' => ['name' => 'Rent'], 'attributes' => ['name' => 'Housing', 'meta' => ['a' => 1]]])
        ->log('Category Updated');

    $this->get("/admin/activity-logs/{$activity->id}")
        ->assertOk()
        ->assertSee('Category Updated')
        ->assertSee('127.0.0.1')
        ->assertSee('Rent')
        ->assertSee('Housing');
});

it('logs admin panel changes with raw old values, without hidden attributes', function () {
    Filament::setServingStatus();

    $category = Category::factory()->make(['name' => 'Before']);
    $category->setHidden(['color'])->save();
    $category->update(['name' => 'After']);

    $created = Activity::where('log_name', 'Resource')->where('event', 'Created')->where('subject_id', $category->id)->sole();
    expect($created->attribute_changes['attributes'])->toHaveKey('name', 'Before')
        ->not->toHaveKey('color');

    $updated = Activity::where('log_name', 'Resource')->where('event', 'Updated')->where('subject_id', $category->id)->sole();
    expect($updated->attribute_changes['old'])->toBe(['name' => 'Before'])
        ->and($updated->attribute_changes['attributes'])->toHaveKey('name', 'After')
        ->and($updated->description)->toContain('Category Updated by');
});

it('records what was deleted through the admin panel', function () {
    Filament::setServingStatus();

    $category = Category::factory()->create(['name' => 'Groceries']);
    $category->delete();

    $deleted = Activity::where('log_name', 'Resource')->where('event', 'Deleted')->where('subject_id', $category->id)->sole();
    expect($deleted->attribute_changes['old'])->toHaveKey('name', 'Groceries');
});

it('does not log writes made outside the admin panel', function () {
    $category = Category::factory()->create();
    $category->update(['name' => 'Renamed']);
    $category->delete();

    expect(Activity::where('log_name', 'Resource')->exists())->toBeFalse();
});

it('does not double-log models that already log themselves', function () {
    Filament::setServingStatus();

    $user = User::factory()->create();
    $user->update(['name' => 'Renamed']);

    expect(Activity::where('log_name', 'Resource')->where('subject_id', $user->id)->exists())->toBeFalse()
        ->and(Activity::where('log_name', 'default')->where('subject_id', $user->id)->exists())->toBeTrue();
});

it('filters the activity log to entries models record about themselves', function () {
    $model = activity()->log('updated');
    $access = activity('Access')->log('logged in');

    Livewire::test(ListActivities::class)
        ->filterTable('log_name', 'default')
        ->assertCanSeeTableRecords([$model])
        ->assertCanNotSeeTableRecords([$access]);
});

it('logs logins under the Access log', function () {
    $user = User::factory()->create();

    event(new Login('web', $user, false));

    $login = Activity::where('log_name', 'Access')->latest('id')->first();
    expect($login->event)->toBe('Login')
        ->and($login->subject_id)->toBe($user->id)
        ->and($login->properties)->toHaveKeys(['ip', 'user_agent']);
});

it('logs sent notifications under the Notification log', function () {
    $user = User::factory()->create();

    event(new NotificationSent($user, new VerifyEmail, 'mail'));

    $logged = Activity::where('log_name', 'Notification')->latest('id')->first();
    expect($logged->event)->toBe('Notification Sent')
        ->and($logged->description)->toBe("VerifyEmail Notification sent to {$user->email}");
});

it('moves v4 tracked changes out of properties when upgrading the table', function () {
    $migration = require database_path('migrations/2026_12_07_000001_upgrade_activity_log_table_to_v5.php');
    $migration->down();

    $id = DB::table('activity_log')->insertGetId([
        'log_name' => 'default',
        'description' => 'updated',
        'properties' => json_encode(['old' => ['name' => 'Rent'], 'attributes' => ['name' => 'Housing'], 'ip' => '127.0.0.1']),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migration->up();

    $row = DB::table('activity_log')->find($id);
    expect(json_decode($row->attribute_changes, true))->toBe(['old' => ['name' => 'Rent'], 'attributes' => ['name' => 'Housing']])
        ->and(json_decode($row->properties, true))->toBe(['ip' => '127.0.0.1'])
        ->and(Schema::hasColumn('activity_log', 'batch_uuid'))->toBeFalse();
});
