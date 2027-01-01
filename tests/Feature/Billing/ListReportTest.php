<?php

namespace Tests\Feature\Billing;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ExpenseCategory;
use App\Models\FinancialYear;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\Receipt;
use App\Models\SalesDocument;
use App\Models\TaxInvoice;
use App\Support\Dashboard;
use App\Support\Period;
use Illuminate\Http\Request;
use Tests\Feature\Admin\AdminTestCase;

/** The month a list opens with, and the report of it. */
class ListReportTest extends AdminTestCase
{
    private Branch $branch;

    private Party $customer;

    private BankAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->branch = Branch::factory()->create(['name' => 'Alpha Branch', 'code' => 'ALP', 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($this->branch)->create();
        $this->customer = Party::factory()->create(['company_name' => 'Asha Traders']);
        $this->customer->branches()->sync([$this->branch->id]);
        $this->bank = BankAccount::factory()->create(['name' => 'HDFC', 'opening_balance' => 100000]);
        $this->bank->branches()->sync([$this->branch->id]);
        $this->actingAs($this->superAdmin());
    }

    private function make(string $model, string $date, string $rate = '1000', array $change = []): SalesDocument
    {
        $this->post('/'.$model::MODULE, $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => $date, 'with_tax' => 1,
            'items' => [['description' => 'Website', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => $rate, 'tax_rate' => '18']],
        ])->assertSessionHasNoErrors();

        return $model::latest('id')->first();
    }

    private function pay(string $amount, string $date, string $method = 'upi'): Receipt
    {
        $this->post('/payment-receipts', ['branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'amount' => $amount, 'receipt_date' => $date, 'account' => $this->bank->uid, 'method' => $method])->assertSessionHasNoErrors();

        return Receipt::latest('id')->first();
    }

    private function spend(string $amount, string $date, string $what): void
    {
        $this->post('/expenses', ['type' => 'other', 'branch' => $this->branch->uid, 'amount' => $amount, 'expense_date' => $date, 'account' => $this->bank->uid,
            'category' => ExpenseCategory::firstWhere(['type' => 'other', 'name' => 'Rent'])->uid, 'description' => $what])->assertSessionHasNoErrors();
    }

    public function test_every_list_opens_with_the_current_month(): void
    {
        foreach ([Proforma::class, TaxInvoice::class, NonTaxInvoice::class] as $model) {
            [$november, $december] = [$this->make($model, '2026-11-30'), $this->make($model, '2026-12-01')];
            $url = '/'.$model::MODULE;
            $what = strtolower($model::LABEL).'s';

            $this->get($url)->assertOk()->assertSee($december->number)->assertDontSee($november->number)
                ->assertSeeInOrder(['This month', 'December 2026, without cancelled'])->assertSee('<option value="2026-12" selected', false)->assertSee('This branch 1')->assertDontSee('filters__clear');
            $this->get("{$url}?period=2026-11")->assertSee($november->number)->assertDontSee($december->number)
                ->assertDontSee('This month')->assertSee('November 2026, without cancelled')->assertSee('filters__clear');
            $this->get("{$url}?period=all")->assertSee($november->number)->assertSee($december->number)->assertSee('This branch 2');
            $this->get("{$url}?period=2026-10")->assertSee("No {$what} in October 2026");
            $this->get("{$url}?period=dates&from=2026-10-01&to=2026-10-31")->assertSee("No {$what} in these dates");
            $this->get("{$url}?q=nobody")->assertSee('Nothing found');
        }

        [$november, $december] = [$this->pay('100', '2026-11-30'), $this->pay('200', '2026-12-01')];
        $this->get('/payment-receipts')->assertOk()->assertSee($december->number)->assertDontSee($november->number)->assertSeeInOrder(['Received this month', '₹200.00', '1 payment, December 2026']);
        $this->get('/payment-receipts?period=2026-11')->assertSee($november->number)->assertDontSee($december->number)->assertSeeInOrder(['₹100.00', '1 payment, November 2026']);
        $this->get('/payment-receipts?period=2026-10')->assertSee('No payment receipts in October 2026');
    }

    public function test_the_button_downloads_what_the_list_shows(): void
    {
        $link = fn (string $route, array $query) => 'href="'.e(route($route, $query)).'" class="btn btn-outline"';

        foreach (['proformas', 'tax-invoices', 'non-tax-invoices', 'payment-receipts'] as $module) {
            $this->get("/{$module}")->assertSee($link("{$module}.report", ['branch' => 'this', 'download' => 'pdf']), false);
            $this->get("/{$module}?branch=all&period=2026-11&customer={$this->customer->uid}")
                ->assertSee($link("{$module}.report", ['branch' => 'all', 'download' => 'pdf', 'customer' => $this->customer->uid, 'period' => '2026-11']), false);
        }

        $this->get('/expenses')->assertSee($link('expenses.report', ['branch' => 'this', 'download' => 'pdf']), false);
        $this->get('/expenses?type=other&month=2026-11')->assertSee($link('expenses.report', ['branch' => 'this', 'download' => 'pdf', 'type' => 'other', 'month' => '2026-11']), false);
    }

    public function test_the_report_of_tax_invoices(): void
    {
        $this->make(TaxInvoice::class, '2026-11-30', '7000');
        $second = $this->make(TaxInvoice::class, '2026-12-10', '2000');
        $first = $this->make(TaxInvoice::class, '2026-12-05', '1000');
        $cancelled = $this->make(TaxInvoice::class, '2026-12-11', '5000');
        $this->patch("/tax-invoices/{$cancelled->uid}/cancel");

        $this->get('/tax-invoices/report')->assertOk()->assertSee('data-paper-frame', false)
            ->assertSee('data-download="Tax invoices December 2026 Alpha Branch"', false)
            ->assertSeeInOrder(['Tax Invoices', 'December 2026', 'Invoices', '2', 'To receive', '₹3,540.00', 'Total', '₹3,540.00', 'Alpha Branch', 'GSTIN: 33DOKPR5517E1ZV',
                $first->number, 'Unpaid', 'Asha Traders', '₹1,000.00', '₹180.00', '₹1,180.00', $second->number, '₹2,360.00', $cancelled->number, 'Cancelled', '—',
                'Total', '₹3,000.00', '₹540.00', '2 invoices. 1 cancelled, listed but not counted.', 'CGST', '₹270.00', 'SGST', '₹270.00'])
            ->assertDontSee('₹5,900.00')->assertDontSee('₹8,260.00');

        $this->get('/tax-invoices/report?period=2026-11')->assertSee('₹8,260.00')->assertDontSee($first->number);
        $this->get("/tax-invoices/report?customer={$this->customer->uid}&status=cancelled&q=asha")->assertSeeInOrder(['Customer: Asha Traders', 'Status: Cancelled', 'Search: asha', $cancelled->number])->assertDontSee($first->number);
        $this->get('/tax-invoices/report?period=2026-10')->assertOk()->assertSee('No tax invoices in this report.');
        $this->get('/tax-invoices/report?branch=all')->assertSee('All branches')->assertSee('ALP');
    }

    public function test_the_report_is_not_cut_into_pages_like_the_list(): void
    {
        foreach (range(1, 22) as $day) {
            $this->make(NonTaxInvoice::class, sprintf('2026-12-%02d', $day), '100');
        }

        $this->get('/non-tax-invoices')->assertSee('of 22');
        $html = $this->get('/non-tax-invoices/report')->assertSee('22 invoices.')->assertSeeInOrder(['Received', 'Balance', '₹2,200.00'])->getContent();
        NonTaxInvoice::each(fn ($invoice) => $this->assertStringContainsString($invoice->number, $html));
    }

    public function test_the_reports_of_proformas_receipts_and_expenses(): void
    {
        $proforma = $this->make(Proforma::class, '2026-12-05', '1000', ['discount' => '80']);
        $this->get('/proformas/report')->assertOk()->assertSee('data-download="Proforma invoices December 2026 Alpha Branch"', false)
            ->assertSeeInOrder(['Proforma Invoices', 'Proformas', '1', 'Net pay', '₹1,100.00', $proforma->number, 'Open', '₹1,000.00', '₹180.00', '₹1,100.00', 'Discount', '-₹80.00']);

        $invoice = $this->make(TaxInvoice::class, '2026-11-05', '1000');
        $this->pay('1500', '2026-12-06');
        $this->pay('300', '2026-12-07', 'cheque');
        $cancelled = $this->pay('999', '2026-12-08');
        $this->patch("/payment-receipts/{$cancelled->uid}/cancel");
        $this->get('/payment-receipts/report')->assertOk()->assertSee('data-download="Payment receipts December 2026 Alpha Branch"', false)
            ->assertSeeInOrder(['Payment Receipts', 'Payments', '2', 'Received', '₹1,800.00', 'UPI', $invoice->number, 'Advance ₹320.00', '₹1,500.00', 'Cheque', '₹300.00', $cancelled->number, 'Cancelled', '—', '2 payments. 1 cancelled', 'UPI', '₹1,500.00', 'Cheque', '₹300.00', 'Received', '₹1,800.00'])
            ->assertDontSee('₹999.00');

        $this->spend('700', '2026-11-20', 'November rent');
        $this->spend('800', '2026-12-20', 'December rent');
        $this->get('/expenses/report')->assertOk()->assertSee('data-download="Expenses December 2026 Alpha Branch"', false)
            ->assertSeeInOrder(['Expenses', 'December 2026', 'Spent', '₹800.00', '20 Dec 2026', 'Other', 'Rent', 'December rent', 'HDFC', '₹800.00', 'Total spent', '₹800.00'])->assertDontSee('November rent');
        $this->get('/expenses/report?month=2026-11')->assertSee('November rent')->assertDontSee('December rent');
        $this->get('/expenses/report?month=all&type=other&q=rent')->assertSeeInOrder(['All months', 'Type: Other', 'Search: rent', '₹1,500.00']);
        $this->get('/expenses/report?month[]=x&q[]=y&type[]=z')->assertOk();
    }

    public function test_who_may_download_a_report(): void
    {
        foreach (['proformas', 'tax-invoices', 'non-tax-invoices', 'payment-receipts'] as $module) {
            $this->actingAs($this->userWith("{$module}.view"))->get("/{$module}")->assertOk()->assertDontSee('Download report');
            $this->get("/{$module}/report")->assertForbidden();
            $this->actingAs($this->userWith("{$module}.view", "{$module}.download"))->get("/{$module}")->assertSee('Download report');
            $this->get("/{$module}/report")->assertOk();
            $this->actingAs($this->userWith("{$module}.download"))->get("/{$module}/report")->assertForbidden();
        }

        $this->actingAs($this->userWith('expenses.view'))->get('/expenses/report')->assertOk();
        $this->actingAs($this->userWith('proformas.view'))->get('/expenses/report')->assertForbidden();
    }

    public function test_without_a_branch_there_is_no_report(): void
    {
        Branch::query()->update(['is_active' => false]);

        foreach (['proformas', 'tax-invoices', 'non-tax-invoices', 'payment-receipts', 'expenses'] as $module) {
            $this->get("/{$module}")->assertOk()->assertDontSee('Download report');
            $this->get("/{$module}/report")->assertRedirect("/{$module}")->assertSessionHas('warning');
        }
    }

    public function test_deleting_goes_back_to_the_month(): void
    {
        $this->delete('/tax-invoices/'.$this->make(TaxInvoice::class, '2026-11-05')->uid)->assertRedirect('/tax-invoices?period=2026-11');
        $this->delete('/tax-invoices/'.$this->make(TaxInvoice::class, '2026-12-05')->uid)->assertRedirect('/tax-invoices');
        $this->delete('/payment-receipts/'.$this->pay('100', '2026-11-05')->uid)->assertRedirect('/payment-receipts?period=2026-11');
        $this->delete("/customers/{$this->customer->uid}/tax-invoices/".$this->make(TaxInvoice::class, '2026-11-05')->uid)->assertRedirect("/customers/{$this->customer->uid}/tax-invoices");
    }

    public function test_the_dashboard_opens_the_lists_with_its_own_dates(): void
    {
        $this->make(TaxInvoice::class, '2026-11-05', change: ['due_date' => '2026-11-10']);
        $this->make(Proforma::class, '2026-11-05');
        $dashboard = fn (string $period) => new Dashboard(auth()->user(), Period::fromRequest(new Request(['period' => $period])));

        $this->assertSame(route('tax-invoices.index', ['branch' => 'all', 'period' => '2026-11']), $dashboard('2026-11')->figures()['billed']['url']);
        $this->assertSame(route('payment-receipts.index', ['branch' => 'all', 'period' => 'fy']), $dashboard('fy')->figures()['received']['url']);

        // What is overdue or open can be from any month.
        $urls = array_column($dashboard('2026-12')->reminders(), 'url');
        $this->assertContains(route('tax-invoices.index', ['branch' => 'all', 'period' => 'all', 'status' => 'overdue']), $urls);
        $this->assertContains(route('proformas.index', ['branch' => 'all', 'period' => 'all', 'status' => 'open']), $urls);
    }
}
