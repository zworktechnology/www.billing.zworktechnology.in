<?php

namespace Tests\Feature\Billing;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use App\Services\CurrentBranch;
use App\Support\Ageing;
use App\Support\Ledger;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Tests\Feature\Admin\AdminTestCase;

class ReportTest extends AdminTestCase
{
    private Branch $branch;

    private Party $customer;

    private BankAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->bank = BankAccount::factory()->create();
        $this->branch = $this->branch('Alpha Branch', 'ALP');
        $this->customer = $this->customer('Asha Traders');
        $this->actingAs($this->superAdmin());
    }

    private function branch(string $name, string $code): Branch
    {
        $branch = Branch::factory()->create(['name' => $name, 'code' => $code, 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($branch)->create(['proforma_code' => 'P'.$code, 'tax_code' => 'T'.$code, 'non_tax_code' => 'N'.$code, 'receipt_code' => 'R'.$code]);
        $this->bank->branches()->attach($branch);

        return $branch;
    }

    private function customer(string $name): Party
    {
        $customer = Party::factory()->create(['company_name' => $name]);
        $customer->branches()->sync(Branch::pluck('id'));

        return $customer;
    }

    private function bill(string $rate, string $date, array $change = [], string $model = NonTaxInvoice::class): TaxInvoice|NonTaxInvoice
    {
        $this->post('/'.$model::MODULE, $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => $date,
            'items' => [['description' => 'Website', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => $rate, 'tax_rate' => '0']],
        ])->assertSessionHasNoErrors();

        return $model::latest('id')->first();
    }

    private function pay(string $amount, string $date, array $change = []): Receipt
    {
        $this->post('/payment-receipts', $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'amount' => $amount,
            'receipt_date' => $date, 'account' => $this->bank->uid, 'method' => 'upi', 'reference' => 'UTR123',
        ])->assertSessionHasNoErrors();

        return Receipt::latest('id')->first();
    }

    public function test_the_ledger_reads_like_a_bank_statement(): void
    {
        $this->patch('/non-tax-invoices/'.$this->bill('999', '2026-12-11')->uid.'/cancel');
        $one = $this->bill('10000', '2026-11-05');
        $this->pay('4000', '2026-11-20');
        $two = $this->bill('5000', '2026-12-10', model: TaxInvoice::class);
        $paid = $this->pay('12000', '2026-12-10'); // the same day: the invoice comes first
        $this->patch('/payment-receipts/'.$this->pay('777', '2026-12-12')->uid.'/cancel');

        $december = new Ledger($this->customer, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
        $this->assertSame(6000.0, $december->opening);
        $this->assertSame([[5000.0, 0.0, 11000.0], [0.0, 12000.0, -1000.0]], array_map(fn ($r) => [$r['debit'], $r['credit'], $r['balance']], $december->rows));
        $this->assertSame([5000.0, 12000.0, -1000.0], [$december->debit, $december->credit, $december->closing]);

        $all = new Ledger($this->customer, null, CarbonImmutable::parse('2026-12-31'));
        $this->assertSame([0.0, 4, -1000.0], [$all->opening, count($all->rows), $all->closing]);

        // The menu: choose the customer and dates, get the ledger book.
        $this->get('/ledger?from=2026-12-01&to=2026-12-31')->assertOk()
            ->assertSeeInOrder(['Asha Traders', '₹6,000.00 Dr', '₹5,000.00', '₹12,000.00', '₹1,000.00 Cr', 'Statement of Asha Traders', 'Total of 1 customer'])->assertSee('data-print=', false)
            ->assertSee('href="'.e(route('ledger.index', ['customer' => $this->customer->uid, 'period' => 'dates', 'from' => '2026-12-01', 'to' => '2026-12-31'])).'" class="icon-btn-sm"', false);
        $this->get("/ledger?customer={$this->customer->uid}&from=2026-12-01&to=2026-12-31")->assertOk()
            ->assertSeeInOrder(['Statement of account', '01 Dec 2026 to 31 Dec 2026', 'Asha Traders', 'Opening balance', '₹6,000.00 Dr', $two->number, '₹11,000.00 Dr', $paid->number, '₹1,000.00 Cr'])
            ->assertSee("for {$one->number}, {$two->number}, advance")->assertDontSee('₹999.00')->assertDontSee('₹777.00');

        $this->get("/ledger?customer={$this->customer->uid}")->assertSee('<span class="cell-title">'.$two::LABEL." {$two->number}</span>", false)
            ->assertSee('<span class="cell-title">Payment received</span>', false);

        // The same inside the customer's page, with this financial year as the first choice.
        $this->get("/customers/{$this->customer->uid}/ledger")->assertOk()->assertSee('value="2026-04-01"', false)
            ->assertSeeInOrder([$one->number, $two->number, $paid->number, 'Closing balance on 22 Dec 2026', '₹1,000.00 Cr'])
            ->assertSee("/customers/{$this->customer->uid}/payment-receipts/{$paid->uid}");
    }

    public function test_odd_dates_and_customers_do_not_break_the_ledger(): void
    {
        $this->bill('10000', '2026-11-05');
        $uid = $this->customer->uid;

        $this->get("/ledger?customer={$uid}&from=2026-12-31&to=2026-11-01")->assertOk()->assertSee('01 Nov 2026 to 31 Dec 2026');
        $this->get("/ledger?customer={$uid}&from=abc&to[]=1")->assertOk()->assertSee('01 Apr 2026 to 22 Dec 2026');
        $this->get("/ledger?customer={$uid}&from=2027-01-05")->assertOk()->assertSee('No invoices or payments in these dates')->assertSee('₹10,000.00 Dr');
        $this->get("/ledger?customer={$uid}&to=2026-12-22")->assertOk()->assertSee('Up to 22 Dec 2026');
        $this->get('/ledger?customer='.Party::factory()->vendor()->create()->uid)->assertOk()->assertSee('Total of 1 customer');
        $this->get('/ledger?period=2026-11')->assertOk()->assertSee('01 Nov 2026 to 30 Nov 2026');
        $this->get('/ledger?period=last-fy')->assertOk()->assertSee('Nothing in these dates');
        $this->get('/ledger?period=2025-01')->assertOk()->assertSee('January 2025');
        $this->get('/ledger?customer[]=1&branch[]=2&period[]=3')->assertOk();
    }

    public function test_the_ledger_of_one_branch(): void
    {
        $first = $this->bill('10000', '2026-12-01');
        $beta = $this->branch('Beta Branch', 'BET');
        $this->customer->branches()->syncWithoutDetaching($beta);
        app(CurrentBranch::class)->switch(auth()->user(), $beta);
        $second = $this->bill('3000', '2026-12-02', ['branch' => $beta->uid]);

        $this->get("/ledger?customer={$this->customer->uid}")->assertSee($first->number)->assertSee('₹13,000.00 Dr');
        $ledger = new Ledger($this->customer, null, CarbonImmutable::today(), $beta);
        $this->assertSame([3000.0, $second->id], [$ledger->closing, $ledger->rows[0]['document']->id]);
    }

    public function test_ageing_sorts_unpaid_invoices_by_days(): void
    {
        $this->assertSame(['current', 'd30', 'd30', 'd60', 'd90', 'older'], array_map(Ageing::bucket(...), [0, 1, 30, 31, 90, 91]));

        $old = $this->bill('10000', '2026-09-01'); // 112 days
        $this->bill('7000', '2026-11-12'); // 40 days
        $later = $this->bill('5000', '2026-12-01', ['due_date' => '2026-12-31']); // not due
        $this->pay('4000', '2026-12-20');
        $asha = $this->customer;
        $this->customer = $this->customer('Bala Stores');
        $this->pay('2500', '2026-12-21'); // only an advance

        $today = new Ageing(CarbonImmutable::today());
        $this->assertSame(['current' => 5000.0, 'd30' => 0.0, 'd60' => 7000.0, 'd90' => 0.0, 'older' => 6000.0], $today->totals());
        $this->assertSame([18000.0, 2500.0], [$today->due(), $today->advance()]);

        // It agrees with the ledger of each customer, one by one and all together.
        $all = Ledger::customers(Period::fromRequest(new Request(['period' => 'all'])));
        $this->assertEquals($today->customers()->pluck('net', 'party.id')->sortKeys()->all(), $all->pluck('closing', 'party.id')->sortKeys()->all());
        foreach ($today->customers() as $row) {
            $this->assertSame($row['net'], (new Ledger($row['party'], null, CarbonImmutable::today()))->closing);
        }

        // On 30 November the payment and the December invoice were not there yet.
        $november = new Ageing(CarbonImmutable::parse('2026-11-30'));
        $this->assertSame(['current' => 0.0, 'd30' => 7000.0, 'd60' => 0.0, 'd90' => 10000.0, 'older' => 0.0], $november->totals());
        $this->assertSame(0.0, $november->advance());

        $this->get('/ageing')->assertOk()->assertSeeInOrder(['To receive', '₹18,000.00', 'Overdue', '₹13,000.00', 'Asha Traders', '3 unpaid invoices', 'Bala Stores', 'Only an advance'])
            ->assertSee('href="'.route('ageing.index', ['customer' => $asha->uid]).'" class="icon-btn-sm"', false)->assertDontSee('/ledger?customer=');
        $this->get("/ageing?customer={$asha->uid}")->assertOk()->assertSeeInOrder([$old->number, '112 days', '₹6,000.00', $later->number, 'Not due yet']);
        $this->get('/ageing?date=2026-01-01')->assertOk()->assertSee('Nothing to receive');
        $this->get('/ageing?date=wrong&customer=nobody')->assertOk()->assertSee('Asha Traders');
    }

    public function test_an_advance_used_later_counts_as_an_advance_before(): void
    {
        $this->pay('8000', '2026-11-10');
        $this->bill('5000', '2026-12-05');

        $november = new Ageing(CarbonImmutable::parse('2026-11-30'));
        $this->assertSame([0.0, 8000.0], [$november->due(), $november->advance()]);
        $now = new Ageing(CarbonImmutable::today());
        $this->assertSame([0.0, 3000.0], [$now->due(), $now->advance()]);
    }

    public function test_reports_need_their_own_permission(): void
    {
        $this->actingAs($this->userWith('customers.view'));
        $this->get('/ledger')->assertForbidden();
        $this->get('/ageing')->assertForbidden();
        $this->get("/customers/{$this->customer->uid}/ledger")->assertForbidden();
        $this->get("/customers/{$this->customer->uid}")->assertOk()->assertDontSee('/ledger');

        $this->actingAs($this->userWith('customers.view', 'reports.ledger'));
        $this->get('/ledger')->assertOk()->assertDontSee('/ageing');
        $this->get("/customers/{$this->customer->uid}/ledger")->assertOk();
    }
}
