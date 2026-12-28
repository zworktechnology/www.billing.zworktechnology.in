<?php

namespace Tests\Feature\Billing;

use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use Tests\Feature\Admin\AdminTestCase;

class ReceiptTest extends AdminTestCase
{
    private Branch $branch;

    private FinancialYear $year;

    private Party $customer;

    private BankAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->branch = Branch::factory()->create(['name' => 'Alpha Branch', 'code' => 'ALP', 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        $this->year = FinancialYear::factory()->for($this->branch)->create();
        $this->customer = $this->customer('Asha Traders');
        $this->bank = BankAccount::factory()->create(['name' => 'HDFC Current']);
        $this->bank->branches()->sync([$this->branch->id]);
        $this->actingAs($this->superAdmin());
    }

    private function customer(string $name): Party
    {
        $customer = Party::factory()->create(['company_name' => $name]);
        $customer->branches()->sync([$this->branch->id]);

        return $customer;
    }

    private function billInput(string $rate, string $date): array
    {
        return [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => $date,
            'items' => [['description' => 'Website', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => $rate, 'tax_rate' => '0']],
        ];
    }

    private function bill(string $rate, string $date, string $model = NonTaxInvoice::class): Bill|TaxInvoice|NonTaxInvoice
    {
        $this->post('/'.$model::MODULE, $this->billInput($rate, $date))->assertSessionHasNoErrors();

        return $model::latest('id')->first();
    }

    private function payInput(string $amount, array $change = []): array
    {
        return $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'amount' => $amount,
            'receipt_date' => '2026-12-22', 'account' => $this->bank->uid, 'method' => 'upi', 'reference' => 'UTR123',
        ];
    }

    private function pay(string $amount, array $change = []): Receipt
    {
        $this->post('/payment-receipts', $this->payInput($amount, $change))->assertSessionHasNoErrors()->assertRedirect();

        return Receipt::latest('id')->first();
    }

    /** @return array<string, string> bill number => amount */
    private function split(Receipt $receipt): array
    {
        return $receipt->allocations()->with('invoice')->get()->pluck('amount', 'invoice.number')->all();
    }

    /** The user's own example: 17,000 + 13,000 + 30,000 + 40,000 to pay, then 20,000 twice. */
    public function test_payments_settle_the_oldest_bill_first(): void
    {
        // Entered out of order and of both types: the invoice date decides.
        $four = $this->bill('40000', '2026-12-04');
        $one = $this->bill('17000', '2026-12-01');
        $three = $this->bill('30000', '2026-12-03', TaxInvoice::class);
        $two = $this->bill('13000', '2026-12-02', TaxInvoice::class);
        $this->get("/customers/{$this->customer->uid}")->assertSeeInOrder(['Invoiced', '₹1,00,000.00', 'Received', '₹0.00', 'Balance due', '₹1,00,000.00', '4 unpaid invoices']);

        $first = $this->pay('20,000');
        $this->assertSame('PR-2627-1226-001', $first->number);
        $this->assertSame([$one->number => '17000.00', $two->number => '3000.00'], $this->split($first));
        $this->assertSame(['0.00', '10000.00'], $first->allocations->pluck('balance')->all());

        $second = $this->pay('20000');
        $this->assertSame('PR-2627-1226-002', $second->number);
        $this->assertSame([$two->number => '10000.00', $three->number => '10000.00'], $this->split($second));

        $this->assertSame([0.0, 0.0, 20000.0, 40000.0], array_map(fn ($b) => $b->fresh()->balance(), [$one, $two, $three, $four]));
        $this->assertSame(['paid', 'paid', 'part', 'unpaid'], array_map(fn ($b) => $b->fresh()->status(), [$one, $two, $three, $four]));
        $this->get("/customers/{$this->customer->uid}")->assertSeeInOrder(['Received', '₹40,000.00', 'Balance due', '₹60,000.00', '2 unpaid invoices']);

        $this->get("/payment-receipts/{$second->uid}")->assertOk()
            ->assertSeeInOrder(['Payment Receipt', 'PR-2627-1226-002', '22 Dec 2026', 'UPI', 'UTR123', '₹20,000.00', 'Received from', 'Asha Traders', $two->number, '₹13,000.00', '₹0.00', '₹10,000.00', $three->number, '₹30,000.00', '₹20,000.00', '₹10,000.00', 'Twenty Thousand Rupees Only', 'computer generated receipt'], false);
        $this->get("/tax-invoices/{$two->uid}")->assertOk()->assertSeeInOrder(['Total', '₹13,000.00', 'Payments', 'PR-2627-1226-001', '₹3,000.00', 'PR-2627-1226-002', '₹10,000.00', 'Received', '₹13,000.00', 'Balance due', '₹0.00'], false)
            ->assertDontSee('Record payment')->assertDontSee('Cancel this invoice');
        $this->get("/tax-invoices/{$three->uid}")->assertSee('Record payment');
        $this->get('/tax-invoices')->assertSeeInOrder(['To receive', '₹20,000.00', '1 unpaid invoice'])->assertSee('Part paid');
        $this->get('/tax-invoices?status=paid')->assertSee($two->number)->assertDontSee($three->number);
        $this->get('/tax-invoices?status=open')->assertSee($three->number)->assertDontSee($two->number);
        $this->get('/payment-receipts')->assertOk()->assertSeeInOrder(['Received this month', '₹40,000.00', 'To receive', '₹60,000.00', 'Advance', '₹0.00']);
        $this->get("/payment-receipts?q={$three->number}")->assertSee($second->number)->assertDontSee($first->number);
    }

    public function test_a_payment_can_be_for_chosen_bills(): void
    {
        $one = $this->bill('4600', '2026-12-01');
        $two = $this->bill('4342', '2026-12-02', TaxInvoice::class);
        $three = $this->bill('1000', '2026-12-03');
        $this->get("/tax-invoices/{$two->uid}")->assertSee("customer={$this->customer->uid}&amp;bill={$two->uid}", false);
        $this->get("/payment-receipts/create?customer={$this->customer->uid}&bill={$two->uid}")->assertOk()->assertSee('data-ticked-bills>["'.$two->uid.'"]', false);

        // The chosen bill first; what is more goes to the oldest one.
        $receipt = $this->pay('4000', ['bills' => ['', $two->uid]]);
        $this->assertSame([$two->number => '4000.00'], $this->split($receipt));
        $page = "/payment-receipts/{$receipt->uid}";
        $this->get("{$page}/edit")->assertOk()->assertSee('data-ticked-bills>["'.$two->uid.'"]', false);

        // A new amount stays with the chosen bill. Other bills move it, and nothing ticked is the oldest first.
        $this->put($page, $this->payInput('5000', ['bills' => ['', $two->uid]]))->assertSessionHasNoErrors();
        $this->assertSame([$two->number => '4342.00', $one->number => '658.00'], $this->split($receipt));
        $before = $receipt->allocations()->pluck('id')->all();
        $this->put($page, $this->payInput('5000', ['bills' => ['', $one->uid, $two->uid]]))->assertSessionHasNoErrors();
        $this->assertSame($before, $receipt->allocations()->pluck('id')->all());
        $this->put($page, $this->payInput('5000', ['bills' => ['', $three->uid, $two->uid]]))->assertSessionHasNoErrors();
        $this->assertSame([$two->number => '4342.00', $three->number => '658.00'], $this->split($receipt));
        $this->put($page, $this->payInput('5000', ['bills' => ['']]))->assertSessionHasNoErrors();
        $this->assertSame([$one->number => '4600.00', $two->number => '400.00'], $this->split($receipt));

        // Paid meanwhile, someone else's, or not a bill at all: nothing is saved.
        foreach ([[$one->uid], ['nope'], ['old'], [$two->uid, $one->uid]] as $bills) {
            $this->post('/payment-receipts', $this->payInput('10', ['bills' => $bills]))->assertSessionHasErrors('bills');
        }
        $this->post('/payment-receipts', $this->payInput('10', ['bills' => 'x']))->assertSessionHasErrors('bills');
        $this->assertSame([1, 1, '5000.00'], [Receipt::count(), BankEntry::count(), $receipt->fresh()->amount]);

        // An invoice can be paid before the old balance, and the old balance can be chosen.
        $this->saveOldBalance('500');
        $this->assertSame([$three->number => '300.00'], $this->split($this->pay('300', ['bills' => [$three->uid]])));
        $this->assertSame(500.0, $this->customer->fresh()->oldBalanceDue());
        $this->pay('200', ['bills' => ['old']]);
        $this->assertSame(300.0, $this->customer->fresh()->oldBalanceDue());
    }

    private function saveOldBalance(string $amount, array $change = []): void
    {
        $this->put("/customers/{$this->customer->uid}", $change + [
            'kind' => 'business', 'company_name' => 'Asha Traders', 'mobile' => '9876543210', 'gst_treatment' => 'unregistered', 'state' => 'Tamil Nadu',
            'payment_days' => 0, 'is_active' => 1, 'branches' => [$this->branch->uid], 'old_balance' => $amount, 'old_balance_date' => '2026-11-30',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->customer->refresh();
    }

    /** What the customer owed from bills made by hand is paid before any invoice. */
    public function test_an_old_balance_is_paid_first_and_shown_everywhere(): void
    {
        $page = "/customers/{$this->customer->uid}";
        $bill = $this->bill('10000', '2026-12-01');
        $this->get("{$page}/edit")->assertOk()->assertSee('Old balance')->assertSee('value="2026-11-30"', false); // the day before the first invoice
        $this->saveOldBalance('₹5,000');
        $this->assertSame([$this->branch->id, '5000.00'], [$this->customer->old_balance_branch_id, $this->customer->old_balance]);

        $this->get($page)->assertSeeInOrder(['Invoiced', '₹10,000.00', 'Balance due', '₹15,000.00', '1 unpaid invoice, old balance ₹5,000.00']);
        $this->get('/customers')->assertOk()->assertSeeInOrder(['Balance due', 'Asha Traders', '₹15,000.00'])->assertDontSee('Old balance');
        $this->get('/vendors')->assertOk()->assertDontSee('Balance due');
        $this->get('/payment-receipts')->assertSeeInOrder(['To receive', '₹15,000.00', 'old balance ₹5,000.00']);
        $this->get('/home')->assertOk()->assertSee('old balance ₹5,000.00');
        $this->get('/payment-receipts/create')->assertOk()->assertSee('₹15,000.00 to pay')->assertSee('"number":"Old balance"', false);

        $first = $this->pay('3000');
        $this->assertSame([[null, '3000.00', '2000.00']], $first->allocations->map(fn ($a) => [$a->invoice_id, $a->amount, $a->balance])->all());
        $second = $this->pay('4000');
        $this->assertSame([[null, '2000.00', '0.00'], [$bill->id, '2000.00', '8000.00']], $second->allocations->map(fn ($a) => [$a->invoice_id, $a->amount, $a->balance])->all());
        $this->assertSame([0.0, 8000.0], [$this->customer->oldBalanceDue(), $bill->fresh()->balance()]);
        $this->get('/customers')->assertSeeInOrder(['Asha Traders', '₹8,000.00']);

        $this->get("/payment-receipts/{$second->uid}")->assertOk()->assertSeeInOrder(['Old balance', '30 Nov 2026', '₹5,000.00', '₹0.00', '₹2,000.00', $bill->number]);
        $this->get("/payment-receipts/{$second->uid}/edit")->assertOk()->assertSee('"number":"Old balance"', false);
        $this->get('/payment-receipts')->assertSee('Old balance: ₹2,000.00');
        $this->get("{$page}/edit")->assertSee('₹5,000.00 of it is paid.');

        $this->get("/ledger?customer={$this->customer->uid}&period=all")->assertOk()->assertSeeInOrder(['30 Nov 2026', 'Old balance', '₹5,000.00 Dr', $bill->number, '₹15,000.00 Dr', 'for Old balance', '₹8,000.00 Dr']);
        $this->get("/ledger?customer={$this->customer->uid}&period=2026-12")->assertOk()->assertSeeInOrder(['Opening balance', '₹5,000.00 Dr', $bill->number, '₹8,000.00 Dr'])->assertDontSee('From earlier bills');
        $this->get('/ledger?period=2026-12')->assertOk()->assertSeeInOrder(['Asha Traders', '₹5,000.00 Dr', '₹10,000.00', '₹7,000.00', '₹8,000.00 Dr']);
        $this->get('/ledger?period=all')->assertOk()->assertSeeInOrder(['Asha Traders', '₹15,000.00', '₹7,000.00', '₹8,000.00 Dr']);
        $this->get("{$page}/ledger")->assertOk()->assertSee('Old balance');

        // As it was before the payments: 1 day late, then the same with everything paid.
        $this->get("/ageing?customer={$this->customer->uid}&date=2026-12-01")->assertOk()->assertSeeInOrder(['Old balance', '30 Nov 2026', '1 day', '₹5,000.00', $bill->number]);
        $this->get("/ageing?customer={$this->customer->uid}")->assertOk()->assertSeeInOrder([$bill->number, '₹8,000.00'])->assertDontSee('From earlier bills');
        $this->get('/ageing')->assertOk()->assertSeeInOrder(['Advance', '₹0.00', 'Asha Traders', '1 unpaid invoice']);
        $this->get('/performance')->assertOk();

        // A corrected amount moves the money on; a cancelled receipt gives it back.
        $this->saveOldBalance('1000');
        $this->assertSame([0.0, 4000.0], [$this->customer->oldBalanceDue(), $bill->fresh()->balance()]);
        $this->patch("/payment-receipts/{$first->uid}/cancel")->assertRedirect();
        $this->patch("/payment-receipts/{$second->uid}/cancel")->assertRedirect();
        $this->assertSame([1000.0, 10000.0], [$this->customer->fresh()->oldBalanceDue(), $bill->fresh()->balance()]);
        $this->saveOldBalance('');
        $this->assertSame([null, null, null], [$this->customer->old_balance, $this->customer->old_balance_date, $this->customer->old_balance_branch_id]);
        $this->get("/payment-receipts/{$first->uid}")->assertOk()->assertSee('Old balance');
        $this->get($page)->assertSeeInOrder(['Balance due', '₹10,000.00', '1 unpaid invoice'])->assertDontSee('old balance ₹');
    }

    public function test_an_old_balance_belongs_to_one_branch_and_is_checked(): void
    {
        $other = Branch::factory()->create(['name' => 'Beta Branch', 'code' => 'BET']);
        $both = ['branches' => [$this->branch->uid, $other->uid]];
        $input = ['kind' => 'business', 'company_name' => 'New Shop', 'mobile' => '9876543211', 'gst_treatment' => 'unregistered', 'state' => 'Tamil Nadu', 'payment_days' => 0, 'is_active' => 1,
            'old_balance' => '700', 'old_balance_date' => '2026-12-01'];

        $this->get('/customers/create')->assertOk()->assertSee('Owed to branch');
        $this->get('/vendors/create')->assertOk()->assertDontSee('Old balance');
        $this->post('/customers', $both + $input)->assertSessionHasErrors('old_balance_branch');
        $this->post('/customers', ['old_balance' => '-5', 'old_balance_date' => '2027-01-01'] + $both + $input)->assertSessionHasErrors(['old_balance', 'old_balance_date']);
        $this->post('/customers', $both + $input + ['old_balance_branch' => $other->uid])->assertSessionHasNoErrors();
        $shop = Party::firstWhere('company_name', 'New Shop');
        $this->assertSame([$other->id, 700.0], [$shop->old_balance_branch_id, $shop->oldBalanceDue()]);
        $this->assertSame([700.0, 0.0], [Party::oldBalances($other), Party::oldBalances($this->branch)]);

        // Money received in this branch does not pay what is owed to the other one.
        $this->assertSame([], $this->split($this->pay('300', ['customer' => $shop->uid])));
        $this->get("/ledger?customer={$shop->uid}&period=all&branch={$this->branch->uid}")->assertOk()->assertSee('₹300.00 Cr');
        $this->get("/ageing?branch={$other->uid}")->assertOk()->assertSeeInOrder(['New Shop', 'Old balance', '₹700.00']);

        // An advance is used as soon as the old balance is entered.
        $this->pay('200');
        $this->saveOldBalance('500');
        $this->assertSame(300.0, $this->customer->oldBalanceDue());

        $empty = $this->customer('No Bills');
        $empty->update(['old_balance' => 50, 'old_balance_date' => '2026-12-01', 'old_balance_branch_id' => $this->branch->id]);
        $this->delete("/customers/{$empty->uid}")->assertSessionHas('warning');
        $this->assertNotSoftDeleted($empty);
    }

    public function test_more_than_is_due_waits_as_advance_for_the_next_bill(): void
    {
        $one = $this->bill('1000', '2026-12-01');
        $receipt = $this->pay('2500.50');
        $this->assertSame(1500.5, $receipt->advance());
        $this->assertSame('Two Thousand Five Hundred Rupees and Fifty Paise Only', $receipt->amountInWords());
        $this->get("/payment-receipts/{$receipt->uid}")->assertSee('Advance for future invoices')->assertSee('₹1,500.50');
        $this->get("/customers/{$this->customer->uid}")->assertSee('₹1,500.50 of it is advance');

        $two = $this->bill('1200', '2026-12-10');
        $this->assertSame('paid', $two->status());
        $three = $this->bill('5000', '2026-12-11');
        $this->assertSame(4699.5, $three->balance());
        $this->assertSame([$one->number => '1000.00', $two->number => '1200.00', $three->number => '300.50'], $this->split($receipt));
        $this->assertSame(0.0, $receipt->fresh()->advance());

        // The next payment goes on where the advance stopped.
        $this->assertSame([$three->number => '4699.50'], $this->split($this->pay('4699.50')));
    }

    public function test_only_this_customer_and_branch_are_settled(): void
    {
        $mine = $this->bill('1000', '2026-12-05');
        $other = $this->customer;
        $this->customer = $this->customer('Other Customer');
        $theirs = $this->bill('1000', '2026-12-01');
        $this->customer = $other;

        $this->pay('5000');
        $this->assertSame([0.0, 1000.0], [$mine->fresh()->balance(), $theirs->fresh()->balance()]);

        $beta = Branch::factory()->create(['code' => 'BET']);
        FinancialYear::factory()->for($beta)->create(['proforma_code' => 'PF', 'tax_code' => 'TX', 'non_tax_code' => 'NB', 'receipt_code' => 'RB']);
        $this->customer->branches()->attach($beta);
        $this->post('/non-tax-invoices', ['branch' => $beta->uid] + $this->billInput('700', '2026-12-06'))->assertSessionHas('warning'); // not switched yet
        $this->assertSame(2, Bill::count());
    }

    public function test_the_payment_reaches_the_bank_and_stays_tied_to_its_receipt(): void
    {
        $this->bill('1000', '2026-12-01');
        $receipt = $this->pay('1000');
        $entry = $receipt->bankEntry;
        $this->assertSame(['in', '1000.00', 'customer', 'Asha Traders', 'upi', 'UTR123'], [$entry->direction, $entry->amount, $entry->category, $entry->person, $entry->method, $entry->reference]);
        $this->assertSame(1000.0, $this->bank->fresh()->balance());

        $this->get("/banks/{$this->bank->uid}")->assertOk()->assertSee(url("/payment-receipts/{$receipt->uid}"))->assertDontSee(url("/bank-entries/{$entry->uid}"));
        $this->get("/bank-entries/{$entry->uid}/edit")->assertRedirect("/banks/{$this->bank->uid}")->assertSessionHas('warning');
        $this->put("/bank-entries/{$entry->uid}", ['amount' => 5])->assertSessionHas('warning');
        $this->delete("/bank-entries/{$entry->uid}")->assertSessionHas('warning');
        $this->assertSame('1000.00', BankEntry::sole()->amount);
    }

    public function test_cancelling_opens_the_bills_and_takes_the_money_out(): void
    {
        $one = $this->bill('1000', '2026-12-01');
        $two = $this->bill('3000', '2026-12-02');
        $first = $this->pay('1500');
        $second = $this->pay('500');

        $this->patch("/payment-receipts/{$first->uid}/cancel")->assertRedirect("/payment-receipts/{$first->uid}")->assertSessionHas('success');
        $this->assertSame([1000.0, 2500.0], [$one->fresh()->balance(), $two->fresh()->balance()]);
        $this->assertSame(500.0, $this->bank->fresh()->balance());
        $this->assertSame([$two->number => '500.00'], $this->split($second)); // what others paid stays where it was
        $this->get("/payment-receipts/{$first->uid}")->assertOk()->assertSee('paper__cancelled')->assertDontSee('Cancel this receipt');
        $this->patch("/payment-receipts/{$first->uid}/cancel")->assertRedirect();
        $this->assertSame(500.0, $this->bank->fresh()->balance());

        // The next payment fills the oldest bill again, under a new number.
        $third = $this->pay('1200');
        $this->assertSame('PR-2627-1226-003', $third->number);
        $this->assertSame([$one->number => '1000.00', $two->number => '200.00'], $this->split($third));
    }

    public function test_a_receipt_can_be_changed(): void
    {
        $one = $this->bill('1000', '2026-12-01');
        $two = $this->bill('3000', '2026-12-02');
        $receipt = $this->pay('1500');
        $later = $this->pay('500');
        $cash = BankAccount::factory()->create(['name' => 'Cash box', 'type' => 'cash']);
        $cash->branches()->sync([$this->branch->id]);
        $page = "/payment-receipts/{$receipt->uid}";

        $this->get($page)->assertSee(url("{$page}/edit"));
        $this->get("{$page}/edit")->assertOk()->assertSee('Edit PR-2627-1226-001')->assertSee('value="UTR123"', false)->assertSee('data-amount="1500.00"', false)
            ->assertSee('"balance":2500,"now":500', false); // 3,000 less the 500 of the other receipt

        // Other details: the invoices keep their share, the bank account follows.
        $before = $receipt->allocations()->pluck('id')->all();
        $this->put($page, $this->payInput('1500', ['receipt_date' => '2026-12-20', 'account' => $cash->uid, 'method' => 'cash', 'reference' => '', 'notes' => 'By hand']))
            ->assertSessionHasNoErrors()->assertRedirect($page);
        $receipt->refresh();
        $this->assertSame(['PR-2627-1226-001', '2026-12-20', 'cash', null, 'By hand'], [$receipt->number, $receipt->receipt_date->format('Y-m-d'), $receipt->method, $receipt->reference, $receipt->notes]);
        $this->assertSame($before, $receipt->allocations()->pluck('id')->all());
        $this->assertSame([1500.0, 500.0], [$cash->fresh()->balance(), $this->bank->fresh()->balance()]);
        $this->assertSame('2026-12-20', $receipt->bankEntry->entry_date->format('Y-m-d'));

        // Less money: the oldest invoice first again. More money: the rest is an advance.
        $this->put($page, $this->payInput('800'))->assertSessionHasNoErrors();
        $this->assertSame([$one->number => '800.00'], $this->split($receipt));
        $this->assertSame([200.0, 2500.0], [$one->fresh()->balance(), $two->fresh()->balance()]);
        $this->put($page, $this->payInput('4000'))->assertSessionHasNoErrors();
        $this->assertSame([$one->number => '1000.00', $two->number => '2500.00'], $this->split($receipt));
        $this->assertSame(500.0, $receipt->fresh()->advance());
        $this->assertSame([$two->number => '500.00'], $this->split($later));
        $this->assertSame([0.0, 4500.0], [$cash->fresh()->balance(), $this->bank->fresh()->balance()]);
        $this->assertSame([2, 2], [Receipt::count(), BankEntry::count()]);
        $this->assertDatabaseHas('auth_logs', ['event' => 'payment_receipt.updated']);
    }

    public function test_what_can_not_be_changed_on_a_receipt(): void
    {
        $receipt = $this->pay('100');
        $page = "/payment-receipts/{$receipt->uid}";

        $this->put($page, $this->payInput('100', ['receipt_date' => '2026-11-30']))->assertSessionHasErrors('receipt_date'); // its number is of December
        $this->put($page, $this->payInput('100', ['customer' => $this->customer('Other')->uid]))->assertSessionHasErrors('customer');
        $this->put($page, $this->payInput('0'))->assertSessionHasErrors('amount');

        // Its own account stays available after it is switched off.
        $this->bank->update(['is_active' => false]);
        $this->get("{$page}/edit")->assertOk()->assertSee('HDFC Current');
        $this->put($page, $this->payInput('150'))->assertSessionHasNoErrors();
        $this->assertSame('150.00', $receipt->fresh()->amount);

        $this->year->forceFill(['closed_at' => now()])->save();
        $this->put($page, $this->payInput('200'))->assertRedirect($page)->assertSessionHas('warning');
        $this->year->forceFill(['closed_at' => null])->save();

        $this->patch("{$page}/cancel");
        $this->get("{$page}/edit")->assertRedirect($page)->assertSessionHas('warning');
        $this->put($page, $this->payInput('200'))->assertSessionHas('warning');
        $this->get($page)->assertDontSee("{$page}/edit");
        $this->assertSame(['150.00', 0], [$receipt->fresh()->amount, BankEntry::count()]);
    }

    public function test_editing_cancelling_and_downloading_have_their_own_permissions(): void
    {
        $bill = $this->bill('1000', '2026-12-01');
        $receipt = $this->pay('400');
        $page = "/payment-receipts/{$receipt->uid}";
        $view = ['payment-receipts.view', 'non-tax-invoices.view'];

        $this->actingAs($this->userWith(...$view));
        $this->get($page)->assertOk()->assertDontSee('data-print=', false)->assertDontSee("{$page}/edit");
        $this->get('/payment-receipts')->assertDontSee('download=pdf')->assertDontSee('print=1')->assertDontSee("{$page}/edit");
        $this->get("/non-tax-invoices/{$bill->uid}")->assertOk()->assertDontSee('data-print=', false);
        $this->get("{$page}/edit")->assertForbidden();
        $this->put($page, $this->payInput('1'))->assertForbidden();

        $this->actingAs($this->userWith('payment-receipts.download', 'non-tax-invoices.download', ...$view));
        $this->get($page)->assertSee('data-format="pdf"', false)->assertSee('data-print=', false);
        $this->get('/payment-receipts')->assertSee("{$page}?download=pdf")->assertSee("{$page}?print=1");
        $this->get('/non-tax-invoices')->assertSee("/non-tax-invoices/{$bill->uid}?print=1");
        $this->get("/non-tax-invoices/{$bill->uid}")->assertSee('data-print=', false);

        $this->actingAs($this->userWith('payment-receipts.update', 'non-tax-invoices.update', ...$view));
        $this->get("{$page}/edit")->assertOk();
        $this->patch("{$page}/cancel")->assertForbidden();
        $this->patch("/non-tax-invoices/{$bill->uid}/cancel")->assertForbidden();

        $this->actingAs($this->userWith('payment-receipts.cancel', 'non-tax-invoices.cancel', ...$view));
        $this->get("{$page}/edit")->assertForbidden();
        $this->patch("{$page}/cancel")->assertSessionHas('success');
        $this->patch("/non-tax-invoices/{$bill->uid}/cancel")->assertSessionHas('success');
    }

    public function test_roles_keep_what_they_could_do_when_permissions_are_split(): void
    {
        $role = $this->userWith('tax-invoices.view', 'payment-receipts.view', 'payment-receipts.update')->roles->first();
        (require database_path('migrations/2026_12_22_000010_split_billing_permissions.php'))->up();

        $this->assertEqualsCanonicalizing(
            ['tax-invoices.view', 'tax-invoices.download', 'payment-receipts.view', 'payment-receipts.download', 'payment-receipts.update', 'payment-receipts.cancel'],
            $role->fresh()->permissions->pluck('name')->all(),
        );
    }

    public function test_an_advance_fills_the_gap_a_cancelled_receipt_leaves(): void
    {
        $one = $this->bill('1000', '2026-12-01');
        $first = $this->pay('1000');
        $second = $this->pay('600');
        $this->assertSame(600.0, $second->advance());

        $this->patch("/payment-receipts/{$first->uid}/cancel");
        $this->assertSame(400.0, $one->fresh()->balance());
        $this->assertSame([$one->number => '600.00'], $this->split($second));
    }

    public function test_an_invoice_with_payments_cannot_lose_them(): void
    {
        $bill = $this->bill('1000', '2026-12-01');
        $receipt = $this->pay('600');
        $url = "/non-tax-invoices/{$bill->uid}";

        $this->patch("{$url}/cancel")->assertSessionHas('warning');
        $this->put($url, $this->billInput('599', '2026-12-01'))->assertSessionHasErrors('items');
        $this->put($url, ['customer' => $this->customer('New One')->uid] + $this->billInput('1000', '2026-12-01'))->assertSessionHasErrors('customer');
        $this->assertSame(400.0, $bill->fresh()->balance());
        $this->assertNull($bill->fresh()->cancelled_at);

        $this->put($url, $this->billInput('2000', '2026-12-01'))->assertSessionHasNoErrors();
        $this->assertSame(1400.0, $bill->fresh()->balance());
        $this->delete("/customers/{$this->customer->uid}")->assertSessionHas('warning');
        $this->assertFalse($this->customer->fresh()->trashed());

        $this->patch("/payment-receipts/{$receipt->uid}/cancel");
        $this->patch("{$url}/cancel")->assertSessionHas('success');

        // An advance paid meanwhile is used when the invoice is opened again.
        $this->pay('500');
        $this->patch("{$url}/restore")->assertSessionHas('success');
        $this->assertSame(1500.0, $bill->fresh()->balance());
    }

    public function test_deleting_a_paid_invoice_gives_the_money_back_to_the_customer(): void
    {
        $one = $this->bill('1000', '2026-12-01');
        $two = $this->bill('300', '2026-12-02');
        $receipt = $this->pay('1000');

        $this->get('/non-tax-invoices')->assertSee("Delete {$one->number}")->assertSee('stays as their advance');
        $this->delete("/non-tax-invoices/{$one->uid}")->assertSessionHas('success');
        $this->assertSoftDeleted($one);
        $this->assertSame([$two->number => '300.00'], $this->split($receipt->fresh()));
        $this->assertSame([700.0, 0.0], [$receipt->fresh()->advance(), $two->fresh()->balance()]);
        $this->assertSame(1, BankEntry::count());
    }

    public function test_a_receipt_can_be_deleted(): void
    {
        $bill = $this->bill('1000', '2026-12-01');
        $receipt = $this->pay('400');
        $page = "/payment-receipts/{$receipt->uid}";

        $this->actingAs($this->userWith('payment-receipts.view', 'payment-receipts.cancel'));
        $this->get('/payment-receipts')->assertDontSee("Delete {$receipt->number}");
        $this->delete($page)->assertForbidden();

        $this->actingAs($this->superAdmin());
        $this->get('/payment-receipts')->assertSee("Delete {$receipt->number}");
        $this->delete($page)->assertRedirect('/payment-receipts');
        $this->assertSoftDeleted($receipt);
        $this->assertSame([1000.0, 0], [$bill->fresh()->balance(), BankEntry::count()]);
        $this->get($page)->assertNotFound();

        // A cancelled one too; numbers are never used twice.
        $second = $this->pay('400');
        $this->assertNotSame($receipt->number, $second->number);
        $this->get('/payment-receipts')->assertDontSee($receipt->number);
        $this->patch("/payment-receipts/{$second->uid}/cancel");
        $this->delete("/payment-receipts/{$second->uid}")->assertSessionHas('success');
        $this->assertSame(1000.0, $bill->fresh()->balance());

        // A closed year stays as it is.
        $third = $this->pay('400');
        $this->year->forceFill(['closed_at' => now()])->save();
        $this->delete("/payment-receipts/{$third->uid}")->assertSessionHas('warning');
        $this->assertNotSoftDeleted($third);
    }

    /** The printed page of an invoice. */
    private function paper(NonTaxInvoice $bill): string
    {
        $this->assertSame(1, preg_match('~<article class="paper".*?</article>~s', $this->get("/non-tax-invoices/{$bill->uid}")->assertOk()->getContent(), $found));

        return $found[0];
    }

    public function test_overdue_and_the_upi_code(): void
    {
        $this->bank->update(['upi_id' => 'zwork@hdfc']);
        $this->post('/non-tax-invoices', ['due_date' => '2026-12-05', 'bank_account' => $this->bank->uid] + $this->billInput('1000', '2026-12-01'))->assertSessionHasNoErrors();
        $bill = NonTaxInvoice::sole();
        $this->assertSame('overdue', $bill->status());
        $this->assertNotNull($full = $bill->upiQr());
        $paper = $this->paper($bill);
        $this->assertStringContainsString('Scan to pay', $paper);

        $this->pay('400');
        $this->assertSame('overdue', $bill->status());
        $this->pay('600');
        $this->assertSame('paid', $bill->status());
        $this->assertSame([$full, $paper], [$bill->upiQr(), $this->paper($bill)]); // the printed bill stays as it was made
    }

    public function test_what_is_typed_is_checked(): void
    {
        $cash = BankAccount::factory()->create(['name' => 'Cash box', 'type' => 'cash']);
        $cash->branches()->sync([$this->branch->id]);
        $elsewhere = BankAccount::factory()->create();

        foreach ([
            ['customer', ['customer' => 'nobody']], ['customer', ['customer' => ['x']]], ['amount', ['amount' => '0']], ['amount', ['amount' => '-5']], ['amount', ['amount' => '1.234']], ['amount', ['amount' => ['x']]],
            ['account', ['account' => $elsewhere->uid]], ['account', ['account' => ['x']]], ['receipt_date', ['receipt_date' => '2026-12-23']], ['receipt_date', ['receipt_date' => '2025-12-23']],
            ['method', ['method' => 'gold']], ['method', ['account' => $cash->uid]],
        ] as [$field, $change]) {
            $this->post('/payment-receipts', $this->payInput('100', $change))->assertSessionHasErrors($field);
        }

        $this->bank->update(['opening_date' => '2026-12-20']);
        $this->post('/payment-receipts', $this->payInput('100', ['receipt_date' => '2026-12-19']))->assertSessionHasErrors('receipt_date');
        $this->assertSame([0, 0], [Receipt::count(), BankEntry::count()]);
        $this->pay('100', ['account' => $cash->uid, 'method' => 'cash']);
        $this->assertSame(100.0, $cash->fresh()->balance());

        // A closed year takes no payments and gives none back.
        $receipt = Receipt::sole();
        $this->year->forceFill(['closed_at' => now()])->save();
        $this->post('/payment-receipts', $this->payInput('100'))->assertSessionHasErrors('receipt_date');
        $this->patch("/payment-receipts/{$receipt->uid}/cancel")->assertSessionHas('warning');
        $this->assertNull($receipt->fresh()->cancelled_at);
        $this->get('/payment-receipts/create')->assertRedirect('/payment-receipts')->assertSessionHas('warning');
    }

    public function test_the_customer_page_keeps_receipts_inside(): void
    {
        $bill = $this->bill('1000', '2026-12-01');
        $tab = "/customers/{$this->customer->uid}/payment-receipts";
        $this->get('/payment-receipts/create')->assertOk()->assertSee('₹1,000.00 to pay')->assertSee($bill->number);
        $this->get("{$tab}/create")->assertOk()->assertSee('action="'.url($tab).'"', false)->assertSee('All payment receipts');

        $this->post($tab, $this->payInput('400'));
        $receipt = Receipt::sole();
        $this->get($tab)->assertOk()->assertSee($receipt->number)->assertSee(url("{$tab}/{$receipt->uid}"));
        $this->get("{$tab}/{$receipt->uid}")->assertOk()->assertSee(url("/customers/{$this->customer->uid}/non-tax-invoices/{$bill->uid}"))->assertSee(url("{$tab}/{$receipt->uid}/cancel"));

        $other = $this->customer('Other');
        $this->get("/customers/{$other->uid}/payment-receipts/{$receipt->uid}")->assertNotFound();

        // Someone inactive can still pay what they owe.
        $this->customer->update(['is_active' => false]);
        $this->get("{$tab}/create")->assertOk();
        $this->pay('600');
        $this->get("{$tab}/create")->assertRedirect($tab);
    }

    public function test_permissions_are_enforced(): void
    {
        $this->bill('1000', '2026-12-01');
        $receipt = $this->pay('400');
        $page = "/payment-receipts/{$receipt->uid}";

        $this->actingAs($this->userWith('customers.view'));
        foreach (['/payment-receipts', '/payment-receipts/create', $page, "/customers/{$this->customer->uid}/payment-receipts"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/payment-receipts', $this->payInput('100'))->assertForbidden();
        $this->patch("{$page}/cancel")->assertForbidden();

        $this->actingAs($this->userWith('payment-receipts.view'));
        $this->get($page)->assertOk()->assertDontSee('Cancel this receipt');
        $this->get('/payment-receipts')->assertOk()->assertDontSee('New receipt');
        $this->assertSame(1, Receipt::count());
    }

    public function test_a_year_with_receipts_keeps_its_code(): void
    {
        $this->pay('100');
        $this->assertSame(['receipt'], $this->year->usedDocuments());
        $this->delete("/admin/financial-years/{$this->year->uid}")->assertSessionHas('warning');
    }
}
