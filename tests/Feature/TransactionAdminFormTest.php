<?php

use App\Filament\Resources\Transactions\Pages\EditTransaction;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    foreach (['ViewAny:Transaction', 'View:Transaction', 'Update:Transaction'] as $permission) {
        $admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->user = User::factory()->create();
    $account = Account::factory()->for($this->user)->create(['currency' => 'USD']);
    $this->purchase = Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $account->id, 'type' => 'expense', 'amount' => 100, 'currency' => 'USD']);
    $this->refund = Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $account->id, 'type' => 'refund', 'amount' => 40, 'currency' => 'USD', 'refund_of_id' => $this->purchase->id]);
});

it('locks what the refund link depends on, on both ends', function (string $which) {
    Livewire::test(EditTransaction::class, ['record' => $this->{$which}->getRouteKey()])
        ->assertOk()
        ->assertFormFieldIsDisabled('amount')
        ->assertFormFieldIsDisabled('type')
        ->assertFormFieldIsDisabled('account_id')
        ->assertFormFieldIsDisabled('transaction_date')
        ->assertFormFieldIsEnabled('description');
})->with(['purchase', 'refund']);

it('offers spending categories on a refund', function () {
    $food = Category::factory()->create(['user_id' => null, 'type' => 'expense', 'name' => 'Food']);
    Category::factory()->create(['user_id' => null, 'type' => 'income', 'name' => 'Salary']);

    Livewire::test(EditTransaction::class, ['record' => $this->refund->getRouteKey()])
        ->assertFormFieldExists('category_id', checkFieldUsing: fn ($field) => array_key_exists($food->id, $field->getOptions()) && ! in_array('Salary', $field->getOptions(), true));
});
