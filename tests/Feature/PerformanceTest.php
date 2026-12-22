<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\FinancialYear;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\TaxInvoice;
use App\Support\Performance;
use App\Support\Period;
use Illuminate\Http\Request;
use Tests\Feature\Admin\AdminTestCase;

class PerformanceTest extends AdminTestCase
{
    private Branch $branch;

    private BankAccount $bank;

    private Party $asha;

    private Party $bala;

    private Party $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->branch = Branch::factory()->create(['name' => 'Alpha', 'code' => 'ALP', 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($this->branch)->create(['proforma_code' => 'P', 'tax_code' => 'T', 'non_tax_code' => 'N', 'receipt_code' => 'R']);
        $this->bank = BankAccount::factory()->create(['name' => 'Main bank', 'opening_balance' => 50000]);
        $this->bank->branches()->attach($this->branch);
        $this->asha = Party::factory()->create(['name' => 'Asha', 'company_name' => 'Asha Traders']);
        $this->bala = Party::factory()->create(['name' => 'Bala', 'company_name' => 'Bala Stores']);
        $this->vendor = Party::factory()->vendor()->create(['name' => 'Deepa', 'company_name' => null]);
        foreach ([$this->asha, $this->bala, $this->vendor] as $party) {
            $party->branches()->attach($this->branch);
        }
        $this->actingAs($this->superAdmin());

        $this->bill($this->asha, '10000', '2026-12-01', TaxInvoice::class); // 11,800 with GST
        $this->pay($this->asha, '11800', '2026-12-11');
        $this->bill($this->bala, '3000', '2026-12-05');
        $this->pay($this->bala, '1000', '2026-12-09');
        $this->spend(2500, ['type' => 'client', 'party_id' => $this->asha->id, 'vendor_id' => $this->vendor->id]);
        $this->spend(4000, ['type' => 'client', 'party_id' => $this->bala->id, 'paid_to' => 'Meta']);
        $this->spend(700, ['type' => 'salary', 'paid_to' => 'deepa ']);
    }

    private function bill(Party $party, string $rate, string $date, string $model = NonTaxInvoice::class): void
    {
        $this->post('/'.$model::MODULE, [
            'branch' => $this->branch->uid, 'customer' => $party->uid, 'invoice_date' => $date,
            'items' => [['description' => 'Website', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => $rate, 'tax_rate' => $model === TaxInvoice::class ? '18' : '0']],
        ])->assertSessionHasNoErrors();
    }

    private function pay(Party $party, string $amount, string $date): void
    {
        $this->post('/payment-receipts', ['branch' => $this->branch->uid, 'customer' => $party->uid, 'amount' => $amount, 'receipt_date' => $date, 'account' => $this->bank->uid, 'method' => 'upi', 'reference' => 'UTR1'])->assertSessionHasNoErrors();
    }

    private function spend(float $amount, array $fields): void
    {
        $expense = (new Expense(['bank_account_id' => $this->bank->id, 'expense_date' => '2026-12-15', 'amount' => $amount]))->forceFill($fields + ['branch_id' => $this->branch->id]);
        $entry = $this->bank->entries()->create($expense->entryFields());
        $expense->forceFill(['bank_entry_id' => $entry->id])->save();
    }

    private function performance(string $period = '2026-12', ?Branch $branch = null): Performance
    {
        return new Performance(Period::fromRequest(Request::create('/', 'GET', ['period' => $period])), $branch);
    }

    public function test_profit_is_collected_minus_gst_and_what_was_spent_on_the_customer(): void
    {
        $rows = $this->performance()->customers();
        $only = fn (Party $p) => array_intersect_key($rows[$p->id], array_flip(['billed', 'collected', 'gst', 'spent', 'profit', 'margin', 'due', 'days']));

        $this->assertSame(['billed' => 11800.0, 'collected' => 11800.0, 'gst' => 1800.0, 'spent' => 2500.0, 'profit' => 7500.0, 'margin' => 75.0, 'due' => 0.0, 'days' => 10], $only($this->asha));
        $this->assertSame(['billed' => 3000.0, 'collected' => 1000.0, 'gst' => 0.0, 'spent' => 4000.0, 'profit' => -3000.0, 'margin' => -300.0, 'due' => 2000.0, 'days' => 4], $only($this->bala));

        $totals = $this->performance()->totals($rows);
        $this->assertSame([14800.0, 12800.0, 6500.0, 4500.0, 700.0, 3800.0], [$totals['billed'], $totals['collected'], $totals['spent'], $totals['profit'], $totals['office'], $totals['left']]);

        // Other dates and branches have only what is still owed
        $this->assertSame([$this->bala->id], $this->performance('2026-11')->customers()->keys()->all());
        $this->assertCount(0, $this->performance('2026-12', Branch::factory()->create(['code' => 'BET']))->customers());
    }

    public function test_bank_money_with_the_customers_name_counts_unless_two_customers_share_it(): void
    {
        $entry = ['entry_date' => '2026-12-20', 'direction' => 'in', 'category' => 'customer', 'amount' => 500, 'person' => 'asha traders', 'branch_id' => $this->branch->id];
        $this->bank->entries()->create($entry)->forceFill(['branch_id' => $this->branch->id])->save();
        $this->assertSame([12300.0, 500.0], [$this->performance()->customers()[$this->asha->id]['collected'], $this->performance()->customers()[$this->asha->id]['direct']]);
        $this->assertSame(12300.0, end($this->performance()->customerChart($this->asha)['months'])['values']['received'] ?? null);

        Party::factory()->create(['company_name' => 'Asha Traders']);
        $this->assertSame(0.0, $this->performance()->customers()[$this->asha->id]['direct']);
    }

    public function test_a_vendor_counts_expenses_chosen_or_typed_by_name(): void
    {
        $row = $this->performance()->vendors()->sole();
        $this->assertSame([3200.0, 2, 1], [$row['paid'], $row['payments'], $row['customers']]);
        $this->assertSame(['Asha Traders' => 2500.0, 'Your own company' => 700.0], $this->performance()->paidFor($this->vendor)->all());

        $this->get("/vendors/{$this->vendor->uid}")->assertOk()->assertSee('₹3,200.00')->assertSee('Who it was for')->assertSee('Asha Traders');
        $this->get("/vendors/{$this->vendor->uid}/expenses")->assertOk()->assertSee('₹3,200.00 in 2 expenses')->assertDontSee('Bala Stores');
    }

    public function test_the_customer_page_shows_profit_and_expenses(): void
    {
        $this->get("/customers/{$this->asha->uid}")->assertOk()->assertSee('Profit from this customer')->assertSee('₹7,500.00')->assertSee('Collected minus ₹1,800.00 GST and spent')->assertSee('1 of 2');
        $this->get("/customers/{$this->bala->uid}/expenses")->assertOk()->assertSee('₹4,000.00 in 1 expense')->assertSee('Meta')->assertDontSee('₹2,500.00');
        $this->get('/expenses/create?type=client&customer='.$this->asha->uid)->assertOk()->assertSee('value="'.$this->asha->uid.'"', false);

        $this->actingAs($this->userWith('customers.view'));
        $this->get("/customers/{$this->asha->uid}")->assertOk()->assertDontSee('Profit from this customer');
        $this->get("/customers/{$this->asha->uid}/expenses")->assertForbidden();
        $this->get('/performance')->assertForbidden();
    }

    public function test_the_performance_page_ranks_customers_and_vendors(): void
    {
        $this->get('/performance?period=2026-12')->assertOk()->assertSeeInOrder(['Top payer', 'Asha Traders', '₹11,800.00 paid', 'Pays the fastest', 'Bala Stores', 'After 4 days', 'Needs a look', 'Bala Stores', 'Spent more than they paid', '1. Asha Traders', '2. Bala Stores']);
        $this->get('/performance?period=2026-12&sort=loss')->assertSeeInOrder(['1. Bala Stores', '2. Asha Traders']);
        $this->get('/performance?period=2026-12&tab=vendors')->assertOk()->assertSee('Deepa')->assertSee('₹3,200.00');
        $this->get('/performance?period=2026-10&sort[]=x&tab[]=y&branch[]=z')->assertOk();
        $this->get('/performance?period=2026-10&tab=vendors')->assertOk()->assertSee('Nothing in these dates');
    }
}
