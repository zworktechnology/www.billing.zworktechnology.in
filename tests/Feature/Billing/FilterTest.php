<?php

namespace Tests\Feature\Billing;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\Receipt;
use App\Models\SalesDocument;
use App\Models\TaxInvoice;
use Tests\Feature\Admin\AdminTestCase;

class FilterTest extends AdminTestCase
{
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->branch = Branch::factory()->create(['code' => 'ALP', 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($this->branch)->create();
        $this->actingAs($this->superAdmin());
    }

    private function customer(string $name): Party
    {
        $customer = Party::factory()->create(['company_name' => $name]);
        $customer->branches()->sync([$this->branch->id]);

        return $customer;
    }

    private function make(string $model, Party $customer, string $date, array $change = []): SalesDocument
    {
        $this->post('/'.$model::MODULE, $change + [
            'branch' => $this->branch->uid, 'customer' => $customer->uid, 'invoice_date' => $date, 'with_tax' => 1,
            'items' => [['description' => 'Website', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => '1000', 'tax_rate' => '0']],
        ])->assertSessionHasNoErrors();

        return $model::latest('id')->first();
    }

    /** @param  array<string, SalesDocument|Receipt>  $all  @param  list<string>  $expected */
    private function assertList(string $url, array $all, array $expected): void
    {
        $html = $this->get($url)->assertOk()->getContent();
        $seen = array_keys(array_filter($all, fn ($d) => str_contains($html, $d->number)));
        $this->assertEqualsCanonicalizing($expected, $seen, $url);
    }

    private function pay(Party $customer, BankAccount $account, string $amount, string $date, string $method): Receipt
    {
        $this->post('/payment-receipts', ['branch' => $this->branch->uid, 'customer' => $customer->uid, 'amount' => $amount, 'receipt_date' => $date, 'account' => $account->uid, 'method' => $method])->assertSessionHasNoErrors();

        return Receipt::latest('id')->first();
    }

    private function account(string $name): BankAccount
    {
        $account = BankAccount::factory()->create(['name' => $name]);
        $account->branches()->sync([$this->branch->id]);

        return $account;
    }

    public function test_invoices_and_receipts(): void
    {
        [$asha, $bala, $chitra] = [$this->customer('Asha'), $this->customer('Bala'), $this->customer('Chitra')];
        [$hdfc, $yes] = [$this->account('HDFC'), $this->account('Yes')];
        $all = [
            'paid' => $this->make(TaxInvoice::class, $asha, '2026-10-05'),
            'part' => $this->make(TaxInvoice::class, $asha, '2026-11-05'),
            'overdue' => $this->make(TaxInvoice::class, $bala, '2026-11-30', ['due_date' => '2026-12-21']),
            'unpaid' => $this->make(TaxInvoice::class, $bala, '2026-12-01', ['due_date' => '2026-12-22']),
            'cancelled' => $this->make(TaxInvoice::class, $chitra, '2026-12-02'),
        ];
        $all['cancelled']->forceFill(['cancelled_at' => now()])->save();
        $receipts = ['bill' => $this->pay($asha, $hdfc, '1400', '2026-11-10', 'upi'), 'advance' => $this->pay($chitra, $yes, '500', '2026-12-10', 'cheque')];

        $url = '/tax-invoices?';
        $this->assertList($url, $all, ['unpaid', 'cancelled']); // the current month
        $this->assertList("{$url}status=open", $all, ['unpaid']);
        $this->assertList("{$url}period=all", $all, array_keys($all));
        foreach (array_keys($all) as $status) {
            $this->assertSame($status, TaxInvoice::find($all[$status]->id)->status());
            $this->assertList("{$url}period=all&status={$status}", $all, [$status]);
        }
        $this->assertList("{$url}period=all&status=open", $all, ['part', 'overdue', 'unpaid']);
        $this->assertList("{$url}period=all&customer={$bala->uid}", $all, ['overdue', 'unpaid']);
        $this->assertList("{$url}customer={$bala->uid}&period=2026-12", $all, ['unpaid']);
        $this->assertList("{$url}period=2026-11", $all, ['part', 'overdue']);
        $this->assertList("{$url}period=fy", $all, array_keys($all));
        $this->assertList("{$url}period=last-fy", $all, []);
        $this->assertList("{$url}period=dates&from=2026-11-05&to=2026-11-30", $all, ['part', 'overdue']);
        $this->assertList("{$url}period=dates&from=2026-11-30&to=2026-11-05", $all, ['part', 'overdue']); // the wrong way round
        $this->assertList("{$url}period=dates&from=2026-12-01", $all, ['unpaid', 'cancelled']);
        $this->assertList("{$url}period=2026-13&status=x&customer=zz&from=abc&q[]=1", $all, ['unpaid', 'cancelled']); // nonsense is ignored

        // The sums are of what was found, without cancelled
        $this->get("{$url}period=2026-11")->assertSeeInOrder(['2 found', 'Total', '₹2,000.00', 'To receive', '₹1,600.00']);
        $this->get($url)->assertDontSee('2 found');

        $this->assertList('/payment-receipts', $receipts, ['advance']); // the current month
        $url = '/payment-receipts?period=all&';
        $this->assertList("{$url}status=advance", $receipts, ['advance']);
        $this->assertList("{$url}status=received", $receipts, ['bill', 'advance']);
        $this->assertList("{$url}status=cancelled", $receipts, []);
        $this->assertList("{$url}account={$yes->uid}", $receipts, ['advance']);
        $this->assertList("{$url}method=upi", $receipts, ['bill']);
        $this->assertList("{$url}customer={$asha->uid}", $receipts, ['bill']);
        $this->assertList('/payment-receipts?period=2026-11', $receipts, ['bill']);
    }

    public function test_proformas(): void
    {
        $asha = $this->customer('Asha');
        $all = [
            'open' => $this->make(Proforma::class, $asha, '2026-12-01', ['valid_until' => '2026-12-22']),
            'expired' => $this->make(Proforma::class, $asha, '2026-12-01', ['valid_until' => '2026-12-21', 'with_tax' => 0]),
            'invoiced' => $this->make(Proforma::class, $asha, '2026-11-01', ['valid_until' => '2026-11-10']),
            'cancelled' => $this->make(Proforma::class, $asha, '2026-11-01'),
        ];
        $all['cancelled']->forceFill(['cancelled_at' => now()])->save();
        $this->make(TaxInvoice::class, $asha, '2026-12-01')->forceFill(['proforma_id' => $all['invoiced']->id])->save();

        $this->assertList('/proformas', $all, ['open', 'expired']); // the current month
        foreach (array_keys($all) as $status) {
            $this->assertSame($status, Proforma::find($all[$status]->id)->status());
            $this->assertList("/proformas?period=all&status={$status}", $all, [$status]);
        }
        $this->assertList('/proformas?type=non-tax', $all, ['expired']);
        $this->assertList('/proformas?type=tax&period=2026-12', $all, ['open']);
    }
}
