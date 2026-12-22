<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\FinancialYear;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Support\Dashboard;
use App\Support\MonthChart;
use App\Support\Period;
use Illuminate\Http\Request;
use Tests\Feature\Admin\AdminTestCase;

class DashboardTest extends AdminTestCase
{
    private Branch $branch;

    private Branch $other;

    private Party $customer;

    private BankAccount $bank;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->bank = BankAccount::factory()->create(['name' => 'Main bank', 'opening_balance' => 50000]);
        $this->branch = $this->branch('Alpha', 'ALP');
        $this->other = $this->branch('Beta', 'BET');
        $this->customer = Party::factory()->create(['name' => 'Asha', 'company_name' => 'Asha Traders', 'birth_date' => '1990-12-25']);
        $this->customer->branches()->sync(Branch::pluck('id'));
        $this->actingAs($this->admin = $this->superAdmin());
    }

    private function branch(string $name, string $code): Branch
    {
        $branch = Branch::factory()->create(['name' => $name, 'code' => $code, 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($branch)->create(['proforma_code' => 'P'.$code, 'tax_code' => 'T'.$code, 'non_tax_code' => 'N'.$code, 'receipt_code' => 'R'.$code]);
        $this->bank->branches()->attach($branch);

        return $branch;
    }

    private function bill(string $rate, string $date, string $model = NonTaxInvoice::class, array $change = []): void
    {
        $this->post('/'.$model::MODULE, $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => $date,
            'items' => [['description' => 'Website', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => $rate, 'tax_rate' => $model === TaxInvoice::class ? '18' : '0']],
        ])->assertSessionHasNoErrors();
    }

    private function pay(string $amount, string $date): void
    {
        $this->post('/payment-receipts', [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'amount' => $amount,
            'receipt_date' => $date, 'account' => $this->bank->uid, 'method' => 'upi', 'reference' => 'UTR123',
        ])->assertSessionHasNoErrors();
    }

    private function spend(float $amount, string $date, Branch $branch, string $type = 'other'): void
    {
        $expense = (new Expense(['bank_account_id' => $this->bank->id, 'expense_date' => $date, 'amount' => $amount]))->forceFill(['type' => $type, 'branch_id' => $branch->id]);
        $entry = $this->bank->entries()->create($expense->entryFields());
        $expense->forceFill(['bank_entry_id' => $entry->id])->save();
    }

    private function dashboard(string $period = '2026-12', ?Branch $branch = null, ?User $user = null): Dashboard
    {
        return new Dashboard($user ?? $this->admin, Period::fromRequest(Request::create('/', 'GET', ['period' => $period])), $branch);
    }

    /** @return array<string, float> */
    private function values(Dashboard $dashboard): array
    {
        return array_map(fn ($f) => $f['value'], $dashboard->figures());
    }

    private function fillUp(): void
    {
        $this->bill('10000', '2026-11-05', NonTaxInvoice::class, ['due_date' => '2026-11-20']);
        $this->bill('1000', '2026-12-10', TaxInvoice::class);
        $this->bill('700', '2026-12-11');
        $this->patch('/non-tax-invoices/'.NonTaxInvoice::latest('id')->first()->uid.'/cancel');
        $this->pay('4000', '2026-12-12');
        $this->spend(600, '2026-12-13', $this->branch, 'salary');
        $this->spend(900, '2026-12-14', $this->other);
        $this->spend(50, '2026-10-02', $this->branch);
    }

    public function test_the_numbers_cover_the_chosen_dates_and_branch(): void
    {
        $this->fillUp();

        // Cancelled invoices don't count. What is owed is always as of today.
        $this->assertSame(['billed' => 1180.0, 'received' => 4000.0, 'spent' => 1500.0, 'due' => 7180.0], $this->values($this->dashboard()));
        $this->assertSame(['billed' => 11180.0, 'received' => 4000.0, 'spent' => 1550.0, 'due' => 7180.0], $this->values($this->dashboard('fy')));
        $this->assertSame(['billed' => 0.0, 'received' => 0.0, 'spent' => 900.0, 'due' => 0.0], $this->values($this->dashboard('2026-12', $this->other)));
        $this->assertSame(['Other' => 900.0, 'Salary' => 600.0], $this->dashboard()->spending()->pluck('value', 'label')->all());

        $banks = $this->dashboard()->banks();
        $this->assertSame(52450.0, $banks['available']);
        $this->assertSame(7180.0, $this->dashboard()->ageing()['due']);
    }

    public function test_the_chart_has_the_months_of_the_chosen_dates(): void
    {
        $this->fillUp();
        $months = fn (string $period) => array_map(fn ($m) => $m['date']->format('Y-m'), $this->dashboard($period)->chart()['months']);

        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], $months('2026-12'));
        $this->assertSame('2026-04', $months('fy')[0]);
        $this->assertCount(9, $months('fy'));
        $this->assertCount(12, $months('last-fy'));
        $this->assertCount(12, $months('all'));

        $chart = $this->dashboard()->chart();
        $this->assertSame(['billed' => 1180.0, 'received' => 4000.0, 'spent' => 1500.0], $chart['months'][5]['values']);
        $this->assertSame(['billed' => 10000.0, 'received' => 0.0, 'spent' => 0.0], $chart['months'][4]['values']);
        $this->assertSame([0.0, 2500.0, 5000.0, 7500.0, 10000.0], $chart['ticks']);
        $this->assertSame(['₹0', '₹950', '₹25K', '₹1.5L', '₹2Cr'], array_map(MonthChart::short(...), [0, 950, 25000, 150000, 20000000]));
        $this->assertTrue($this->dashboard('2025-01')->chart()['empty']);
    }

    public function test_reminders_show_what_is_late_and_what_is_coming_up(): void
    {
        $this->fillUp();
        $this->post('/proformas', ['branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => '2026-12-20', 'with_tax' => '0',
            'items' => [['description' => 'App', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => '500', 'tax_rate' => '0']]]);
        $this->assertSame(1, Proforma::count());

        $list = collect($this->dashboard()->reminders());
        $this->assertSame(['1 overdue invoice', '1 open proforma', 'Birthday'], $list->take(3)->pluck('title')->all());
        $this->assertSame(['₹6,000.00', '₹500.00', '25 Dec'], $list->take(3)->pluck('side')->all());
        $this->assertSame('Asha, Asha Traders', $list[2]['note']);
        $this->assertTrue($list->contains(fn ($r) => $r['title'] === 'GSTR-1' && str_contains($r['note'], 'December 2026, Alpha') && $r['side'] === '11 Jan'));
    }

    public function test_the_page_shows_it_all(): void
    {
        $this->fillUp();

        $this->get('/home')->assertOk()->assertSeeInOrder(['Dashboard', 'Welcome back', 'All branches', 'December 2026', 'Billed', '₹1,180.00', 'Received', '₹4,000.00', 'Spent', '₹1,500.00', 'To receive', '₹7,180.00',
            'Money by month', 'Jul 2026 to Dec 2026', 'Show as a table', 'To do and coming up', '1 overdue invoice', 'Waiting for payment', 'Who owes the most', 'Asha Traders', 'What was spent on', 'Bank and cash', 'Main bank', 'Latest invoices', 'Latest payments']);
        $this->get('/home?branch=this&period=fy')->assertOk()->assertSee('₹11,180.00');
        $this->get('/home?period=nonsense&branch[]=x')->assertOk();

        // Every link on it opens.
        preg_match_all('/<main.*<\/main>/s', $this->get('/home')->getContent(), $main);
        preg_match_all('/href="([^"#]+)"/', $main[0][0], $links);
        $this->assertGreaterThan(15, count($links[1]));

        foreach (array_unique($links[1]) as $link) {
            $this->assertSame(200, $this->get(html_entity_decode($link))->status(), $link);
        }
    }

    public function test_an_empty_company_has_a_dashboard_too(): void
    {
        $this->get('/home')->assertOk()->assertSee('Nothing in these months yet.')->assertSee('Every invoice is paid.');
        $this->assertSame(0, Receipt::count());
    }

    public function test_everyone_sees_only_what_their_role_allows(): void
    {
        $this->fillUp();

        // Tax invoices only: the other type is in no total.
        $tax = $this->userWith('tax-invoices.view');
        $this->assertSame(['billed' => 1180.0, 'due' => 1180.0], $this->values($this->dashboard('fy', null, $tax)));
        $this->actingAs($tax)->get('/home')->assertOk()->assertSee('Latest invoices')
            ->assertDontSee('Main bank')->assertDontSee('Spent')->assertDontSee('Latest payments')->assertDontSee('Who owes the most')->assertDontSee('Birthday')->assertDontSee('GSTR-1');

        $this->actingAs($this->userWith('banks.view'))->get('/home')->assertOk()->assertSee('Main bank')->assertDontSee('Billed')->assertDontSee('Money by month');
        $this->actingAs(User::factory()->create()->assignRole('Client'))->get('/home')->assertOk()->assertSee('Your role has no pages yet')->assertDontSee('₹');
    }
}
