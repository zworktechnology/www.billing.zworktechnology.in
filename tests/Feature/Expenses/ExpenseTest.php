<?php

namespace Tests\Feature\Expenses;

use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialYear;
use App\Models\Party;
use App\Support\CardBills;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Admin\AdminTestCase;

class ExpenseTest extends AdminTestCase
{
    private Branch $branch;

    private FinancialYear $year;

    private BankAccount $bank;

    private BankAccount $cash;

    private BankAccount $card;

    private ExpenseCategory $tea;

    private ExpenseCategory $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->branch = Branch::factory()->create(['code' => 'ALP']);
        $this->year = FinancialYear::factory()->for($this->branch)->create();
        $this->bank = $this->account('HDFC Current', 'current', 100000);
        $this->cash = $this->account('Petty box', 'cash', 5000);
        $this->card = $this->account('HDFC Card', 'card', 0);
        $this->tea = ExpenseCategory::firstWhere(['type' => 'petty_cash', 'name' => 'Tea and snacks']);
        $this->rent = ExpenseCategory::firstWhere(['type' => 'other', 'name' => 'Rent']);
        Storage::fake('local');
        $this->actingAs($this->superAdmin());
    }

    private function account(string $name, string $type, float $opening): BankAccount
    {
        $account = BankAccount::factory()->create(['name' => $name, 'type' => $type, 'opening_balance' => $opening]);
        $account->branches()->sync([$this->branch->id]);

        return $account;
    }

    private function input(string $type, array $change = []): array
    {
        return $change + ['type' => $type, 'branch' => $this->branch->uid, 'amount' => '1,000', 'expense_date' => '2026-12-22'] + match ($type) {
            'credit_card' => ['account' => $this->card->uid, 'description' => 'Figma'],
            'petty_cash' => ['account' => $this->cash->uid, 'category' => $this->tea->uid],
            'salary' => ['account' => $this->bank->uid, 'paid_to' => 'Ravi', 'salary_month' => '2026-11'],
            'client' => ['account' => $this->bank->uid, 'description' => 'Domain'],
            'personal' => ['account' => $this->bank->uid, 'category' => ExpenseCategory::firstWhere(['type' => 'personal', 'name' => 'Shopping'])->uid],
            default => ['account' => $this->bank->uid, 'category' => $this->rent->uid, 'description' => 'Office rent'],
        };
    }

    private function spend(string $type, array $change = []): Expense
    {
        $this->post('/expenses', $this->input($type, $change))->assertSessionHasNoErrors()->assertRedirect('/expenses?month=2026-12');

        return Expense::latest('id')->first();
    }

    public function test_every_type_takes_its_money_from_the_right_account(): void
    {
        $client = Party::factory()->create(['company_name' => 'Asha Traders']);
        $client->branches()->sync([$this->branch->id]);

        foreach (array_keys(Expense::TYPES) as $type) {
            $this->get("/expenses/create?type={$type}")->assertOk()->assertSee(Expense::TYPES[$type]['about']);
        }

        $this->get('/expenses/create?type=salary')->assertSeeInOrder(['HDFC Current', 'HDFC Card', 'Petty box']); // the bank is chosen first

        $petty = $this->spend('petty_cash');
        $this->assertSame(['cash', 'Petty Cash · Tea and snacks', 'out', '1000.00'], [$petty->method, $petty->bankEntry->details, $petty->bankEntry->direction, $petty->bankEntry->amount]);
        $this->assertSame('card', $this->spend('credit_card')->method);
        $salary = $this->spend('salary');
        $this->assertSame(['Ravi', 'Salary for Nov 2026', null], [$salary->bankEntry->person, $salary->bankEntry->details, $salary->bankEntry->method]);
        $this->assertSame('Client Payments · Asha Traders · Domain', $this->spend('client', ['customer' => $client->uid, 'description' => 'Domain'])->bankEntry->details);
        $this->assertNull($this->spend('other', ['customer' => $client->uid, 'salary_month' => '2026-11'])->party_id); // fields of other types are ignored

        $this->assertSame([97000.0, 4000.0, -1000.0], array_map(fn ($a) => $a->fresh()->balance(), [$this->bank, $this->cash, $this->card]));
        $this->get('/expenses')->assertOk()->assertSeeInOrder(['₹5,000.00', 'December 2026', 'Credit Card', '₹1,000.00', 'Petty Cash', 'Salary', 'Client Payments', 'Personal', 'Other'])->assertSee('Asha Traders');
        $this->get('/expenses?type=salary')->assertSee('Salary for Nov 2026')->assertDontSee('Office rent');
        $this->get("/expenses?category={$this->tea->uid}")->assertSee('Petty box')->assertDontSee('Office rent');
        $this->get('/expenses?q=ravi')->assertSee('Salary for Nov 2026')->assertDontSee('Office rent');
        $this->get('/expenses?month=2026-11')->assertSee('No expenses in November 2026');
        $this->get('/expenses?month=all')->assertSee('Office rent');
        $this->get('/expenses?month[]=x&q[]=y&type[]=z')->assertOk();

        $this->delete("/customers/{$client->uid}")->assertSessionHas('warning');
        $this->assertFalse($client->fresh()->trashed());
    }

    public function test_what_is_typed_is_checked(): void
    {
        foreach ([
            ['petty_cash', 'category', ['category' => '']], ['petty_cash', 'account', ['account' => 'nope']],
            ['credit_card', 'description', ['description' => '']], ['salary', 'paid_to', ['paid_to' => ' ']], ['salary', 'salary_month', ['salary_month' => '2020-01']],
            ['client', 'customer', []], ['client', 'customer', ['customer' => Party::factory()->create()->uid]], ['client', 'customer', ['customer' => ['x']]],
            ['other', 'amount', ['amount' => '0']], ['other', 'amount', ['amount' => ['x']]], ['other', 'expense_date', ['expense_date' => '2026-12-23']],
            ['other', 'expense_date', ['expense_date' => '2024-01-01']], ['other', 'category', ['category' => 'nope']], ['other', 'category', ['category' => '']], ['other', 'category', ['category' => $this->tea->uid]], ['petty_cash', 'category', ['category' => $this->rent->uid]], ['other', 'account', ['account' => ['x']]],
        ] as [$type, $field, $change]) {
            $this->post('/expenses', $this->input($type, $change))->assertSessionHasErrors($field);
        }
        $this->post('/expenses', $this->input('other', ['type' => 'gift']))->assertSessionHasErrors('type');
        $this->post('/expenses', $this->input('other', ['branch' => 'other']))->assertSessionHas('warning');
        $this->assertSame([0, 0], [Expense::count(), BankEntry::count()]);

        $this->cash->update(['is_active' => false]);
        $this->get('/expenses/create?type=petty_cash')->assertOk()->assertSee('HDFC Current');
        BankAccount::query()->update(['is_active' => false]);
        $this->get('/expenses/create?type=petty_cash')->assertOk()->assertSee('No account yet');
        $this->get('/banks/create?type=cash')->assertSee('value="cash" selected', false);
    }

    public function test_changing_and_deleting_keep_the_account_right(): void
    {
        $expense = $this->spend('other');
        $this->get("/expenses/{$expense->uid}/edit")->assertOk()->assertSee('Office rent');
        $this->put("/expenses/{$expense->uid}", $this->input('other', ['amount' => '250', 'account' => $this->cash->uid, 'category' => ExpenseCategory::firstWhere('name', 'EB bill')->uid]))->assertSessionHasNoErrors();
        $this->assertSame([100000.0, 4750.0], [$this->bank->fresh()->balance(), $this->cash->fresh()->balance()]);
        $entry = BankEntry::sole();
        $this->assertSame(['Other · EB bill · Office rent', 'cash'], [$entry->details, $entry->method]);

        // The entry is only changed through its expense.
        $this->get("/banks/{$this->cash->uid}")->assertSee(url("/expenses/{$expense->uid}"))->assertDontSee(url("/bank-entries/{$entry->uid}"));
        $this->get("/bank-entries/{$entry->uid}/edit")->assertSessionHas('warning');
        $this->delete("/bank-entries/{$entry->uid}")->assertSessionHas('warning');
        $this->assertSame(1, BankEntry::count());

        $this->year->forceFill(['closed_at' => now()])->save();
        $this->delete("/expenses/{$expense->uid}")->assertSessionHas('warning');
        $this->put("/expenses/{$expense->uid}", $this->input('other'))->assertSessionHas('warning');
        $this->post('/expenses', $this->input('other'))->assertSessionHasErrors('expense_date');
        $this->year->forceFill(['closed_at' => null])->save();

        $this->delete("/expenses/{$expense->uid}")->assertSessionHas('success');
        $this->assertSame([0, 0, 5000.0], [Expense::count(), BankEntry::count(), $this->cash->fresh()->balance()]);
    }

    public function test_a_credit_card_owes_until_it_is_paid(): void
    {
        $this->card->update(['overdraft_limit' => 1500]);
        $this->post('/expenses', $this->input('credit_card'))->assertSessionHas('success', 'Expense saved. ₹1,000.00 is now to pay on HDFC Card. This one is on the bill of 21 Jan 2027.')->assertSessionMissing('warning');
        $this->post('/expenses', $this->input('credit_card'))->assertSessionHas('warning');
        $this->get("/banks/{$this->card->uid}")->assertOk()->assertSee('Over its card limit')->assertSee('Pay this card');
        $this->get("/bank-entries/create?type=transfer&to={$this->card->uid}")->assertOk()->assertSee('value="'.$this->card->uid.'" selected', false);
        $this->post('/bank-entries', ['type' => 'transfer', 'account' => $this->bank->uid, 'to_account' => $this->card->uid, 'entry_date' => '2026-12-22', 'amount' => '2000'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 98000.0], [$this->card->fresh()->balance(), $this->bank->fresh()->balance()]);
        $this->assertSame(2000.0, (float) Expense::sum('amount')); // paying the card is not a second expense

        // Never stores a card number, and customers can't pay into a card.
        $this->post('/banks', ['name' => 'ICICI Card', 'type' => 'card', 'bank_name' => 'ICICI', 'account_number' => '4111111111111111', 'opening_balance' => '-500', 'opening_date' => '2026-12-01', 'overdraft_limit' => '9000', 'bill_day' => '5', 'is_active' => 1, 'branches' => [$this->branch->uid]])->assertSessionHasNoErrors();
        $new = BankAccount::firstWhere('name', 'ICICI Card');
        $this->assertSame([null, -500.0, -9000.0], [$new->account_number, $new->balance(), $new->floor()]);
        $this->get('/payment-receipts/create')->assertOk()->assertSee('HDFC Current')->assertDontSee('HDFC Card');
        $this->get('/non-tax-invoices/create')->assertOk()->assertSee('HDFC Current')->assertDontSee('HDFC Card');
    }

    public function test_every_type_can_be_paid_from_any_account(): void
    {
        $client = Party::factory()->create();
        $client->branches()->sync([$this->branch->id]);

        foreach (array_keys(Expense::TYPES) as $type) {
            $this->get("/expenses/create?type={$type}")->assertOk()->assertSee('HDFC Current</option>', false)->assertSee('HDFC Card</option>', false)->assertSee('Petty box</option>', false);

            foreach ([$this->bank, $this->cash, $this->card] as $account) {
                $this->assertSame($account->id, $this->spend($type, ['account' => $account->uid, 'customer' => $client->uid])->bankEntry->bank_account_id);
            }
        }
    }

    public function test_a_card_is_billed_every_month_and_paid_from_the_bank(): void
    {
        $this->card->update(['overdraft_limit' => 10000, 'bill_day' => 21]);
        $spend = fn (string $date, string $amount, string $type = 'credit_card') => $this->post('/expenses', $this->input($type, ['account' => $this->card->uid, 'expense_date' => $date, 'amount' => $amount]))->assertSessionHasNoErrors();
        $pay = fn (string $date, string $amount) => $this->post('/bank-entries', ['type' => 'transfer', 'account' => $this->bank->uid, 'to_account' => $this->card->uid, 'entry_date' => $date, 'amount' => $amount])->assertSessionHasNoErrors();
        $bills = fn () => new CardBills($this->card->fresh());

        $spend('2026-10-20', '100');            // bill of 21 Oct
        $spend('2026-10-21', '200');            // first day of the next bill
        $spend('2026-11-20', '300');            // its last day
        $spend('2026-11-21', '1000');           // bill of 21 Dec
        $spend('2026-12-20', '500', 'other');   // any type of expense can be on it
        $spend('2026-12-21', '50');             // not billed yet
        $pay('2026-11-01', '100');              // the bill of 21 Oct is paid in full

        $card = $bills();
        $this->assertSame(['2026-12-21', '2026-11-21', '2026-10-21'], array_map(fn ($b) => $b['date']->format('Y-m-d'), array_slice($card->bills, 0, 3)));
        $this->assertSame([2000.0, 500.0, 100.0], array_column(array_slice($card->bills, 0, 3), 'amount')); // the unpaid 500 is on the next bill too
        $this->assertSame([['To pay', 'info'], ['Added to the next bill', 'muted'], ['Paid', 'ok']], array_map(CardBills::status(...), array_slice($card->bills, 0, 3)));
        $this->assertSame([2050.0, 2000.0, 50.0, 7950.0, '2027-01-21'], [$card->owed, $card->due, $card->unbilled, $card->available, $card->next->format('Y-m-d')]);

        $this->get("/banks/{$this->card->uid}")->assertOk()->assertSeeInOrder(['Pay the bill', 'Bill to pay', '₹2,000.00', 'Not billed yet', '₹50.00', 'Limit left', '₹7,950.00', '₹2,050.00 of ₹10,000.00 used']);
        $this->get("/banks/{$this->card->uid}/bills")->assertOk()->assertSeeInOrder(['21 Dec 2026', '21 Nov to 20 Dec 2026', 'To pay', '₹1,500.00', '₹2,000.00', '₹500.00 from before', '21 Nov 2026', '21 Oct 2026', 'Paid']);
        $this->get("/banks/{$this->bank->uid}/bills")->assertNotFound();
        $this->get('/banks')->assertSee('₹2,000.00 bill to pay');

        // Expenses show the bill, and can be listed bill by bill.
        $this->get('/expenses')->assertSeeInOrder(['Credit card bills', 'HDFC Card', 'Bill to pay', '₹2,000.00', 'Next bill, 21 Jan 2027', 'Bill of 21 Dec 2026']);
        $this->spend('other', ['expense_date' => '2026-12-01', 'amount' => '777']);
        $this->get('/expenses?month=2026-12-21')->assertOk()->assertSee('₹1,500.00')->assertDontSee('₹777.00');
        $this->get('/expenses?month=2026-12-22')->assertOk()->assertSee('₹777.00'); // not a bill date, so this month

        // The form to pay it starts with the bill.
        $this->get("/bank-entries/create?type=transfer&to={$this->card->uid}")->assertOk()->assertSee('Pay HDFC Card')->assertSee('value="2000.00"', false)->assertSee('Card bill of 21 Dec 2026');

        $pay('2026-12-22', '1500');
        $this->assertSame([500.0, ['Part paid', 'warn'], 50.0], [$bills()->due, CardBills::status($bills()->bills[0]), $bills()->unbilled]);
        $pay('2026-12-22', '550');
        $card = $bills();
        $this->assertSame([0.0, 0.0, 0.0, 10000.0], [$card->owed, $card->due, $card->unbilled, $card->available]); // the whole limit is free again
        $this->assertSame(['Paid', 'Paid', 'Paid'], array_map(fn ($b) => CardBills::status($b)[0], array_slice($card->bills, 0, 3)));
        $this->get('/expenses')->assertDontSee('Bill to pay');
    }

    public function test_categories(): void
    {
        $this->get('/expense-categories')->assertOk()->assertSeeInOrder(['Petty Cash', 'Tea and snacks', 'Personal', 'Shopping', 'Other', 'EB bill', 'Rent']);
        $this->post('/expense-categories', ['type' => 'petty_cash', 'name' => '  Office   supplies '])->assertSessionHasNoErrors();
        $new = ExpenseCategory::firstWhere('name', 'Office supplies');
        $this->post('/expense-categories', ['type' => 'petty_cash', 'name' => 'Office supplies'])->assertSessionHasErrorsIn('petty_cash', 'name');
        $this->post('/expense-categories', ['type' => 'other', 'name' => 'Office supplies'])->assertSessionHasNoErrors(); // a list of its own
        $this->post('/expense-categories', ['type' => 'salary', 'name' => 'Bonus'])->assertSessionHasErrors('type');
        $this->put("/expense-categories/{$new->uid}", ['name' => 'Cleaning'])->assertSessionHasErrorsIn($new->uid, 'name');
        $this->put("/expense-categories/{$new->uid}", ['name' => 'Supplies'])->assertSessionHasNoErrors();
        $this->delete("/expense-categories/{$new->uid}")->assertSessionHas('success');

        $this->spend('petty_cash');
        $this->delete("/expense-categories/{$this->tea->uid}")->assertSessionHas('warning');
        $this->assertNotNull($this->tea->fresh());
    }

    public function test_a_personal_expense_works_like_the_others_but_has_no_gst(): void
    {
        $this->branch->forceFill(['files_gst' => true, 'gstin' => '27AAPFU0939F1ZV'])->save();
        $this->get('/expenses/create?type=other')->assertSee('name="gst_amount"', false);
        $this->get('/expenses/create?type=personal')->assertSee('Shopping</option>', false)->assertDontSee('EB bill</option>', false)->assertDontSee('name="gst_amount"', false);

        $expense = $this->spend('personal', ['gst_amount' => '100', 'description' => 'Shoes']);
        $this->assertSame([null, 'Personal · Shopping · Shoes', 99000.0], [$expense->gst_amount, $expense->bankEntry->details, $this->bank->fresh()->balance()]);
        $this->get('/expenses?type=personal')->assertOk()->assertSee('Shopping</option>', false)->assertDontSee('EB bill</option>', false);
        $this->post('/expenses', $this->input('personal', ['category' => $this->rent->uid]))->assertSessionHasErrors('category');
        $this->post('/expense-categories', ['type' => 'personal', 'name' => 'School fees'])->assertSessionHasNoErrors();
    }

    public function test_the_type_can_be_changed(): void
    {
        $this->branch->forceFill(['files_gst' => true, 'gstin' => '27AAPFU0939F1ZV'])->save();
        $expense = $this->spend('other', ['gst_amount' => '100', 'supplier_gstin' => '33DOKPR5517E1ZV', 'paid_to' => 'Ravi']);
        $page = "/expenses/{$expense->uid}";
        $this->assertSame('100.00', $expense->gst_amount);

        $this->get("{$page}/edit")->assertOk()->assertSee("{$page}/edit?type=personal")->assertDontSee('The type changes from');
        $this->get("{$page}/edit?type=personal")->assertOk()->assertSee('The type changes from Other to Personal when you save.')->assertSee('Shopping</option>', false)->assertSee('value="Ravi"', false);
        $this->assertSame('other', $expense->fresh()->type); // only looking changes nothing

        $this->put($page, $this->input('personal', ['category' => $this->rent->uid]))->assertSessionHasErrors('category');
        $this->put($page, $this->input('other', ['type' => 'gift']))->assertSessionHasErrors('type');
        $this->assertSame('other', $expense->fresh()->type);

        // The GST is no longer claimed, and the bank entry follows.
        $this->put($page, $this->input('personal', ['paid_to' => 'Ravi']))->assertSessionHasNoErrors();
        $expense->refresh();
        $this->assertSame(['personal', 'Shopping', null, null, 'Personal · Shopping'], [$expense->type, $expense->category->name, $expense->gst_amount, $expense->supplier_gstin, $expense->bankEntry->details]);
        $this->assertSame([99000.0, 1], [$this->bank->fresh()->balance(), BankEntry::count()]);

        $this->get("{$page}/edit?type=salary")->assertOk()->assertSee('value="2026-12" selected', false);
        $vendor = Party::factory()->create(['type' => 'vendor', 'company_name' => 'Meta Ads']);
        $client = Party::factory()->create();
        $vendor->branches()->sync([$this->branch->id]);
        $client->branches()->sync([$this->branch->id]);
        $this->put($page, $this->input('client', ['customer' => $client->uid, 'vendor' => $vendor->uid]))->assertSessionHasNoErrors();
        $this->assertSame([$client->id, null], [$expense->fresh()->party_id, $expense->fresh()->expense_category_id]);
        $this->get("{$page}/edit?type=petty_cash")->assertOk()->assertSee('value="Meta Ads"', false); // the vendor's name stays

        foreach (['salary', 'credit_card', 'petty_cash', 'other'] as $type) {
            $this->put($page, $this->input($type))->assertSessionHasNoErrors();
            $this->assertSame([$type, null, null], [$expense->fresh()->type, $expense->fresh()->party_id, $expense->fresh()->vendor_id]);
        }
        $this->assertNull($expense->fresh()->salary_month);
    }

    public function test_permissions_are_enforced(): void
    {
        $expense = $this->spend('other');
        $page = "/expenses/{$expense->uid}";

        $this->actingAs($this->userWith('banks.view'));
        foreach (['/expenses', '/expenses/create', "{$page}/edit", '/expense-categories'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/expenses', $this->input('other'))->assertForbidden();
        $this->delete($page)->assertForbidden();

        $this->actingAs($this->userWith('expenses.view'));
        $this->get('/expenses')->assertOk()->assertSee('Office rent')->assertDontSee('New expense')->assertDontSee("{$page}/edit");
        $this->put($page, $this->input('other'))->assertForbidden();
    }

    public function test_a_new_expense_starts_with_the_account_used_last(): void
    {
        $second = $this->account('Zz box', 'cash', 900);
        $this->spend('petty_cash', ['account' => $second->uid]);

        $this->get('/expenses/create?type=petty_cash')->assertOk()->assertSeeInOrder(['value="'.$second->uid.'"', 'selected>Zz box'], false);
    }

    public function test_a_branch_with_nothing_shows_the_other_branches(): void
    {
        $this->spend('other');
        $empty = Branch::factory()->create(['code' => 'EMP']);
        auth()->user()->forceFill(['current_branch_id' => $empty->id])->save();
        $this->app->forgetScopedInstances();

        $this->get('/expenses')->assertOk()->assertSee('Office rent');
        $this->get('/expenses?branch=this')->assertOk()->assertDontSee('Office rent');
    }

    public function test_every_type_can_be_viewed_printed_and_downloaded(): void
    {
        $client = Party::factory()->create();
        $client->branches()->sync([$this->branch->id]);

        foreach (array_keys(Expense::TYPES) as $type) {
            $page = "/expenses/{$this->spend($type, $type === 'client' ? ['customer' => $client->uid] : [])->uid}";
            $this->get($page)->assertOk()->assertSee('Expense Voucher')->assertSee('Rupees')->assertSee('data-print=', false)->assertSee('data-format="pdf"', false);
            $this->get('/expenses')->assertSee("{$page}?print=1")->assertSee("{$page}?download=pdf");
        }

        $this->actingAs($this->userWith('banks.view'))->get($page)->assertForbidden();
        $this->actingAs($this->userWith('expenses.view'))->get($page)->assertOk()->assertDontSee("{$page}/edit")->assertDontSee('Delete this expense');
    }

    public function test_each_type_asks_for_its_own_fields(): void
    {
        $always = ['amount', 'expense_date', 'account', 'reference', 'file'];

        foreach ([
            'credit_card' => ['description', 'notes'], 'petty_cash' => ['category', 'paid_to', 'description'], 'salary' => ['paid_to', 'salary_month', 'description'],
            'client' => ['customer', 'paid_to', 'vendor', 'description'], 'other' => ['category', 'paid_to', 'description'], 'personal' => ['category', 'paid_to', 'description'],
        ] as $type => $own) {
            preg_match_all('/<(?:input|select|textarea)[^>]* name="(\w+)"/', strstr($this->get("/expenses/create?type={$type}")->assertOk()->getContent(), 'data-expense-form'), $found);
            $this->assertEqualsCanonicalizing([...$always, ...$own, '_token', 'type', 'branch'], $found[1], $type);
        }

        $this->get('/expenses/create?type=petty_cash')->assertSee('Tea and snacks')->assertDontSee('EB bill</option>', false);
        $this->get('/expenses/create?type=other')->assertSee('EB bill</option>', false)->assertDontSee('Tea and snacks');
        $this->get('/expenses?type=other')->assertSee('EB bill</option>', false)->assertDontSee('Tea and snacks');
        $this->get('/expenses')->assertSee('<optgroup label="Petty Cash">', false)->assertSee('<optgroup label="Other">', false);
    }

    public function test_a_client_payment_can_name_the_vendor(): void
    {
        $client = Party::factory()->create(['company_name' => 'Asha Traders']);
        $vendor = Party::factory()->vendor()->create(['company_name' => 'Host Co']);
        $client->branches()->sync([$this->branch->id]);
        $input = ['customer' => $client->uid, 'vendor' => $vendor->uid];

        $this->post('/expenses', $this->input('client', $input))->assertSessionHasErrors('vendor'); // not in this branch
        $vendor->branches()->sync([$this->branch->id]);
        $this->post('/expenses', $this->input('client', ['vendor' => $client->uid] + $input))->assertSessionHasErrors('vendor');

        $expense = $this->spend('client', $input);
        $this->assertSame([$vendor->id, 'Host Co'], [$expense->vendor_id, $expense->bankEntry->person]);
        $this->assertSame('Billing desk', $this->spend('client', ['paid_to' => 'Billing desk'] + $input)->bankEntry->person);
        $this->get('/expenses?q=host')->assertOk()->assertSee('Host Co')->assertSee('Billing desk');
        $this->delete("/vendors/{$vendor->uid}")->assertSessionHas('warning');
        $this->assertFalse($vendor->fresh()->trashed());
    }

    public function test_a_bill_can_be_uploaded_replaced_and_removed(): void
    {
        $files = fn () => Storage::disk('local')->allFiles('expenses');
        $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%âãÏÓ\n1 0 obj\n<<>>\nendobj\n%%EOF");

        // The content decides, not the name.
        file_put_contents($script = tempnam(sys_get_temp_dir(), 'bill'), '<?php echo 1;');
        $this->post('/expenses', $this->input('other', ['file' => new UploadedFile($script, 'bill.pdf', 'application/pdf', test: true)]))->assertSessionHasErrors('file');
        $this->post('/expenses', $this->input('other', ['file' => $pdf('big.pdf')->size(6000)]))->assertSessionHasErrors('file');
        $this->post('/expenses', $this->input('other', ['file' => 'text']))->assertSessionHasErrors('file');
        $this->assertSame([], $files());

        $expense = $this->spend('other', ['file' => $pdf('Rent <Dec>.pdf')]);
        $page = "/expenses/{$expense->uid}";
        $this->assertSame('Rent Dec.pdf', $expense->file_name);
        $this->assertSame(["expenses/{$expense->file}"], $files());
        $this->get('/expenses')->assertSee("{$page}/file");
        $this->get("{$page}/edit")->assertSee('Rent Dec.pdf')->assertSee('Replace the file');
        $this->get("{$page}/file")->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');

        // Kept when nothing is chosen, exchanged when something is.
        $this->put($page, $this->input('other', ['amount' => '5']))->assertSessionHasNoErrors();
        $this->assertSame($expense->file, $expense->fresh()->file);
        $this->put($page, $this->input('other', ['file' => UploadedFile::fake()->image('photo.png')]))->assertSessionHasNoErrors();
        $this->assertSame('photo.png', $expense->fresh()->file_name);
        $this->assertSame(["expenses/{$expense->fresh()->file}"], $files());

        $this->actingAs($this->userWith('banks.view'))->get("{$page}/file")->assertForbidden();
        $this->actingAs($this->superAdmin());

        $this->put($page, $this->input('other', ['remove_file' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([null, []], [$expense->fresh()->file, $files()]);
        $this->get("{$page}/file")->assertNotFound();

        $this->put($page, $this->input('other', ['file' => $pdf('a.pdf')]));
        $this->delete($page)->assertSessionHas('success');
        $this->assertSame([], $files());
    }
}
