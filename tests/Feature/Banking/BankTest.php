<?php

namespace Tests\Feature\Banking;

use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminTestCase;

class BankTest extends AdminTestCase
{
    private Branch $alpha;

    private Branch $beta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->alpha = Branch::factory()->create(['name' => 'Alpha Branch', 'code' => 'ALP']);
        $this->beta = Branch::factory()->create(['name' => 'Beta Branch', 'code' => 'BET']);
    }

    private function account(array $change = [], ?array $branches = null): BankAccount
    {
        $account = BankAccount::factory()->create($change + ['opening_date' => '2026-04-01']);
        $account->branches()->sync(array_map(fn ($b) => $b->id, $branches ?? [$this->alpha]));

        return $account;
    }

    private function accountInput(array $change = []): array
    {
        return $change + [
            'name' => 'HDFC Current', 'type' => 'current', 'bank_name' => 'HDFC Bank', 'account_number' => '1234 5678 9012', 'ifsc' => 'hdfc0001234',
            'opening_balance' => '1,00,000.50', 'opening_date' => '2026-04-01', 'is_active' => 1, 'branches' => [$this->alpha->uid],
        ];
    }

    private function entryInput(BankAccount $account, array $change = []): array
    {
        return $change + [
            'type' => 'in', 'account' => $account->uid, 'branch' => $this->alpha->uid, 'entry_date' => '2026-12-10',
            'amount' => '2,500.25', 'category' => 'customer', 'person' => 'Asha Traders', 'method' => 'upi', 'reference' => 'UTR123',
        ];
    }

    public function test_permissions_are_enforced_separately(): void
    {
        $account = $this->account();
        $entry = BankEntry::factory()->create(['bank_account_id' => $account->id, 'branch_id' => $this->alpha->id]);

        $this->get('/banks')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/banks')->assertForbidden();

        $this->actingAs($this->userWith('banks.view'))->get('/banks')->assertOk()->assertSee($account->name)->assertDontSee('New account')->assertDontSee('New entry');
        $this->get("/banks/{$account->uid}")->assertOk()->assertDontSee("/bank-entries/{$entry->uid}", false);
        $this->get('/banks/create')->assertForbidden();
        $this->post('/banks', $this->accountInput())->assertForbidden();
        $this->put("/banks/{$account->uid}", $this->accountInput())->assertForbidden();
        $this->delete("/banks/{$account->uid}")->assertForbidden();
        $this->get('/bank-entries/create')->assertForbidden();
        $this->post('/bank-entries', $this->entryInput($account))->assertForbidden();
        $this->put("/bank-entries/{$entry->uid}", $this->entryInput($account))->assertForbidden();
        $this->delete("/bank-entries/{$entry->uid}")->assertForbidden();

        $accountant = Role::findByName('Accountant');
        $this->assertTrue($accountant->hasPermissionTo('bank-entries.create'));
        $this->assertFalse($accountant->hasPermissionTo('bank-entries.delete'));
    }

    public function test_add_and_change_an_account(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/banks/create')->assertOk()->assertSeeInOrder(['Account name', 'Bank name', 'Opening balance', 'Branches']);
        $this->post('/banks', $this->accountInput())->assertSessionHasNoErrors();

        $account = BankAccount::sole();
        $this->assertSame(100000.50, $account->balance());
        $this->assertSame('123456789012', $account->account_number);
        $this->assertStringNotContainsString('123456789012', DB::table('bank_accounts')->value('account_number'));
        $this->get("/banks/{$account->uid}")->assertOk()->assertSee('₹1,00,000.50')->assertSee('Opening balance');
        $this->get("/banks/{$account->uid}/details")->assertOk()->assertSee('•••• 9012')->assertDontSee('123456789012')->assertSee('HDFC0001234');

        $this->post('/banks', $this->accountInput())->assertSessionHasErrors('name');
        $this->post('/banks', $this->accountInput(['name' => 'B', 'opening_balance' => '-5']))->assertSessionHasErrors('opening_balance');
        $this->post('/banks', $this->accountInput(['name' => 'B', 'opening_date' => '2026-12-23']))->assertSessionHasErrors('opening_date');
        $this->post('/banks', $this->accountInput(['name' => 'B', 'ifsc' => 'X', 'account_number' => '12', 'bank_name' => '', 'branches' => []]))->assertSessionHasErrors(['ifsc', 'account_number', 'bank_name', 'branches']);

        // Cash has no bank details, even if some were typed first.
        $this->put("/banks/{$account->uid}", $this->accountInput(['name' => 'Petty cash', 'type' => 'cash', 'branches' => [$this->alpha->uid, $this->beta->uid]]))->assertSessionHasNoErrors();
        $account->refresh();
        $this->assertNull($account->bank_name);
        $this->assertNull($account->account_number);
        $this->assertCount(2, $account->branches);
        $this->get("/banks/{$account->uid}/activity")->assertOk()->assertSee('Account added')->assertSee('Account details changed');
    }

    public function test_the_balance_follows_every_entry(): void
    {
        $this->actingAs($this->superAdmin());
        $account = $this->account(['opening_balance' => 1000]);

        $this->get('/bank-entries/create')->assertOk()->assertSee('Received from');
        $this->post('/bank-entries', $this->entryInput($account))->assertRedirect("/banks/{$account->uid}")->assertSessionHas('success', "Money in saved. {$account->name} now has ₹3,500.25.");
        $this->post('/bank-entries', $this->entryInput($account, ['type' => 'out', 'category' => 'rent', 'amount' => '500']))->assertSessionHasNoErrors();
        $this->assertSame(3000.25, $account->balance());

        $in = BankEntry::where('direction', 'in')->sole();
        $this->get("/bank-entries/{$in->uid}/edit")->assertOk()->assertSee('value="2500.25"', false)->assertSee('Edit money in');
        $this->put("/bank-entries/{$in->uid}", $this->entryInput($account, ['amount' => '100', 'type' => 'out']))->assertSessionHasNoErrors();
        $this->assertSame('in', $in->fresh()->direction); // the kind of entry doesn't change
        $this->assertSame(600.0, $account->balance());

        $this->delete("/bank-entries/{$in->uid}")->assertSessionHas('success');
        $this->assertSame(500.0, $account->balance());
        $this->get("/banks/{$account->uid}/activity")->assertSee('₹2,500.25 in recorded')->assertSee('₹100.00 in changed')->assertSee('₹100.00 in deleted');

        $this->post('/bank-entries', $this->entryInput($account, ['type' => 'out', 'category' => 'rent', 'amount' => '600']))->assertSessionHas('warning');
        $this->assertSame(-100.0, $account->balance());
    }

    public function test_running_balance_is_right_whatever_the_order_and_filters(): void
    {
        $this->actingAs($this->superAdmin());
        $account = $this->account(['opening_balance' => 100]);
        $add = fn (string $date, string $way, $amount, ?string $who = null) => BankEntry::factory()->create(['bank_account_id' => $account->id, 'branch_id' => $this->alpha->id, 'entry_date' => $date, 'direction' => $way, 'amount' => $amount, 'person' => $who]);
        $add('2026-12-10', 'in', '50.10');
        $add('2026-12-12', 'out', '20', 'Landlord');
        $add('2026-12-05', 'in', '5.20'); // entered last, but earlier
        $add('2026-12-10', 'out', '1');

        $running = fn ($q = '') => $this->get("/banks/{$account->uid}{$q}")->assertOk()->viewData('entries')->map(fn ($e) => round(100 + $e->running, 2))->all();
        $this->assertSame([134.3, 154.3, 155.3, 105.2], $running());
        $this->assertSame([134.3], $running('?q=Landlord'));
        $this->assertSame([155.3, 105.2], $running('?direction=in'));
        $this->assertSame([154.3, 155.3], $running('?from=2026-12-06&to=2026-12-11'));
        $this->assertSame([134.3], $running('?q=20.00'));
        $this->get("/banks/{$account->uid}?from=soon&q[]=x&direction=up")->assertOk();
    }

    public function test_the_statement(): void
    {
        $this->actingAs($this->superAdmin());
        $bank = $this->account(['name' => 'Main bank', 'opening_balance' => 1000, 'opening_date' => '2026-04-10']);
        $cash = $this->account(['name' => 'Cash box', 'type' => 'cash', 'opening_date' => '2026-04-10']);
        $this->post('/bank-entries', $this->entryInput($bank, ['amount' => '500', 'entry_date' => '2026-11-05', 'person' => 'Asha']))->assertSessionHasNoErrors();
        $this->post('/bank-entries', ['type' => 'transfer', 'account' => $bank->uid, 'to_account' => $cash->uid, 'entry_date' => '2026-12-10', 'amount' => '300'])->assertSessionHasNoErrors();
        $url = "/banks/{$bank->uid}/statement";

        $this->get($url)->assertOk()->assertSee('data-print=', false)->assertSee('data-format="pdf"', false)
            ->assertSeeInOrder(['10 Apr 2026', 'Opening balance', '₹1,000.00', 'Asha', '₹500.00', '₹1,500.00', 'Transfer to Cash box', '₹300.00', '₹1,200.00']);
        $this->get("{$url}?period=2026-12")->assertOk()->assertSeeInOrder(['Opening balance', '₹1,500.00', 'Transfer to Cash box', 'Closing balance', '₹1,200.00'])->assertDontSee('Asha');
        $this->get("{$url}?from=2020-01-01&to=2020-02-01")->assertOk()->assertSee('0 in these dates');
        $this->get("/banks/{$bank->uid}?from=2026-12-01&to=2026-12-31")->assertOk()->assertSee('statement?print=1&amp;from=2026-12-01&amp;to=2026-12-31', false);

        $this->actingAs($this->userWith('customers.view'))->get($url)->assertForbidden();
    }

    public function test_a_transfer_moves_money_between_two_accounts(): void
    {
        $this->actingAs($this->superAdmin());
        $bank = $this->account(['name' => 'Main bank', 'opening_balance' => 1000]);
        $cash = $this->account(['name' => 'Cash box', 'type' => 'cash'], [$this->beta]);
        $input = fn (array $c = []) => $c + ['type' => 'transfer', 'account' => $bank->uid, 'to_account' => $cash->uid, 'entry_date' => '2026-12-10', 'amount' => '300'];

        $this->get('/bank-entries/create?type=transfer')->assertOk()->assertSee('To account');
        $this->post('/bank-entries', $input(['to_account' => $bank->uid]))->assertSessionHasErrors('to_account');
        $this->post('/bank-entries', $input())->assertSessionHasNoErrors();
        $this->assertSame([700.0, 300.0], [$bank->balance(), $cash->balance()]);
        $this->get("/banks/{$bank->uid}")->assertSee('Transfer to Cash box');
        $this->get("/banks/{$cash->uid}")->assertSee('Transfer from Main bank');

        // Not income or spending in the totals of all accounts.
        $this->assertSame(['in' => 0.0, 'out' => 0.0], $this->get('/banks?branch=all')->assertSee('₹1,000.00')->viewData('month'));

        // Changing or deleting either half changes both.
        $in = $cash->entries()->sole();
        $this->assertSame($this->beta->id, $in->branch_id);
        $this->get("/bank-entries/{$in->uid}/edit")->assertOk()->assertSee('Edit transfer');
        $this->put("/bank-entries/{$in->uid}", $input(['amount' => '450']))->assertSessionHasNoErrors();
        $this->assertSame([550.0, 450.0], [$bank->balance(), $cash->balance()]);
        $this->delete("/bank-entries/{$in->uid}");
        $this->assertSame([1000.0, 0.0], [$bank->balance(), $cash->balance()]);
        $this->assertSame(0, BankEntry::count());
    }

    public function test_wrong_entries_are_refused(): void
    {
        $this->actingAs($this->superAdmin());
        $account = $this->account();
        $closed = $this->account(['is_active' => false]);

        foreach ([['amount' => '0'], ['amount' => '-5'], ['amount' => '1.234'], ['amount' => ''], ['entry_date' => '2026-12-23'], ['entry_date' => '2026-03-31'], ['category' => 'rent'],
            ['branch' => $this->beta->uid], ['account' => $closed->uid], ['account' => (string) $account->id]] as $bad) {
            $this->post('/bank-entries', $this->entryInput($account, $bad))->assertSessionHasErrors(array_key_first($bad));
        }
        $this->post('/bank-entries', $this->entryInput($account, ['type' => 'gift']))->assertSessionHasErrors('type');
        $this->assertSame(0, BankEntry::count());
    }

    public function test_a_closed_financial_year_is_locked(): void
    {
        $this->actingAs($this->superAdmin());
        $account = $this->account(['opening_date' => '2025-04-01']);
        $entry = BankEntry::factory()->create(['bank_account_id' => $account->id, 'branch_id' => $this->alpha->id, 'entry_date' => '2026-02-01']);
        $year = FinancialYear::factory()->for($this->alpha)->starting(2025)->create();
        $year->forceFill(['closed_at' => now()])->save();

        $this->get("/bank-entries/{$entry->uid}/edit")->assertSessionHas('warning');
        $this->put("/bank-entries/{$entry->uid}", $this->entryInput($account))->assertSessionHas('warning');
        $this->delete("/bank-entries/{$entry->uid}")->assertSessionHas('warning');
        $this->post('/bank-entries', $this->entryInput($account, ['entry_date' => '2026-02-02']))->assertSessionHasErrors('entry_date');
        $this->assertSame('1000.00', $entry->fresh()->amount);
        $this->post('/bank-entries', $this->entryInput($account))->assertSessionHasNoErrors();
    }

    public function test_what_can_be_deleted(): void
    {
        $this->actingAs($this->superAdmin());
        $account = $this->account();
        $entry = BankEntry::factory()->create(['bank_account_id' => $account->id, 'branch_id' => $this->alpha->id, 'entry_date' => '2026-06-01']);

        $this->delete("/banks/{$account->uid}")->assertSessionHas('warning');
        $this->put("/banks/{$account->uid}", $this->accountInput(['opening_date' => '2026-06-02']))->assertSessionHasErrors('opening_date');
        $this->delete("/admin/branches/{$this->alpha->uid}")->assertSessionHas('warning');
        $this->assertModelExists($account);

        $entry->delete();
        $this->delete("/banks/{$account->uid}")->assertSessionHas('success');
        $this->assertModelMissing($account);
    }

    public function test_the_list_shows_the_current_branch(): void
    {
        $mine = $this->account(['name' => 'Alpha bank', 'opening_balance' => 100]);
        $this->account(['name' => 'Beta bank', 'opening_balance' => 50], [$this->beta]);

        $this->actingAs($this->superAdmin())->get('/banks')->assertSee('Alpha bank')->assertDontSee('Beta bank');
        $this->assertSame(150.0, $this->get('/banks?branch=all')->assertSee('Beta bank')->viewData('total'));
        $this->get("/banks/{$mine->id}")->assertNotFound();
    }
}
