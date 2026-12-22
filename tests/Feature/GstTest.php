<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\FinancialYear;
use App\Models\GstFiling;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\TaxInvoice;
use App\Support\Dashboard;
use App\Support\GstRegistration;
use App\Support\GstReturn;
use App\Support\Period;
use Tests\Feature\Admin\AdminTestCase;

class GstTest extends AdminTestCase
{
    private const OURS = '33DOKPR5517E1ZV';

    private const MUMBAI = '27AAPFU0939F1ZV';

    private Branch $branch;

    private BankAccount $bank;

    private Party $local;

    private Party $mumbai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-05 10:00');
        $this->branch = Branch::factory()->create(['name' => 'Alpha', 'code' => 'ALP', 'gstin' => self::OURS, 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($this->branch)->create();
        $this->bank = BankAccount::factory()->create(['name' => 'Main bank', 'opening_balance' => 500000]);
        $this->bank->branches()->attach($this->branch);
        $this->local = $this->customer('Local Shop', ['gst_treatment' => 'unregistered', 'gstin' => null, 'state' => 'Tamil Nadu']);
        $this->mumbai = $this->customer('Mumbai Traders', ['gst_treatment' => 'regular', 'gstin' => self::MUMBAI, 'state' => 'Maharashtra']);
        $this->actingAs($this->superAdmin());
    }

    private function customer(string $name, array $fields): Party
    {
        $party = Party::factory()->create(['company_name' => $name] + $fields);
        $party->branches()->attach($this->branch);

        return $party;
    }

    private function bill(Party $party, string $rate, string $date = '2026-11-10', string $tax = '18', string $model = TaxInvoice::class): void
    {
        $this->post('/'.$model::MODULE, [
            'branch' => $this->branch->uid, 'customer' => $party->uid, 'invoice_date' => $date,
            'items' => [['description' => 'Website', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => $rate, 'tax_rate' => $tax]],
        ])->assertSessionHasNoErrors();
    }

    private function expense(array $change = [])
    {
        return $this->post('/expenses', $change + ['type' => 'credit_card', 'branch' => $this->branch->uid, 'account' => $this->bank->uid, 'amount' => '1,180', 'expense_date' => '2026-11-15', 'description' => 'Figma', 'gst_amount' => '180', 'supplier_gstin' => self::MUMBAI]);
    }

    private function november(): GstReturn
    {
        $registration = GstRegistration::all()->sole();
        $period = $registration->periods()['112026'];

        return new GstReturn($registration, $period['from'], $period['to']);
    }

    public function test_sales_go_into_the_right_table(): void
    {
        $far = $this->customer('Pune Walk-in', ['gst_treatment' => 'unregistered', 'gstin' => null, 'state' => 'Maharashtra']);
        $abroad = $this->customer('Acme Inc', ['gst_treatment' => 'overseas', 'gstin' => null, 'state' => null, 'country' => 'USA']);
        $this->bill($this->local, '1000');
        $this->bill($this->mumbai, '2000');
        $this->bill($far, '3000');
        $this->bill($far, '100000');
        $this->bill($abroad, '5000', tax: '0');
        $this->bill($this->local, '900');
        $this->patch('/tax-invoices/'.TaxInvoice::latest('id')->first()->uid.'/cancel');
        $this->bill($this->local, '7000', '2026-12-01');

        $return = $this->november();
        $sections = $return->sections();
        $this->assertSame(['b2b' => 2000.0, 'sez' => 0.0, 'b2cl' => 100000.0, 'export' => 5000.0, 'b2cs' => 4000.0], array_map(fn ($s) => $s['taxable'], $sections));
        $this->assertSame([360.0, 0.0, 0.0], [$sections['b2b']['igst'], $sections['b2b']['cgst'], $sections['b2b']['sgst']]);
        $this->assertSame([540.0, 90.0, 90.0], [$sections['b2cs']['igst'], $sections['b2cs']['cgst'], $sections['b2cs']['sgst']]);
        $this->assertSame(['taxable' => 111000.0, 'igst' => 18900.0, 'cgst' => 90.0, 'sgst' => 90.0, 'tax' => 19080.0], $return->output());
        $this->assertSame([106000.0, 5000.0, 0.0], array_column($return->supplies(), 'taxable'));
        $this->assertSame(['27-Maharashtra' => 103000.0], $return->otherStates()->map(fn ($s) => $s['taxable'])->all());
        $this->assertEqualsCanonicalizing(['B2B 2000', 'B2C 104000', 'B2C 5000'], $return->hsn()->map(fn ($h) => "{$h['type']} {$h['taxable']}")->all());
        $this->assertSame([[6, 1]], array_map(fn ($d) => [$d['total'], $d['cancelled']], $return->documents()));

        $this->get('/gst/gstr-1?period=112026')->assertOk()->assertSeeInOrder(['Customers with GSTIN (B2B)', '₹2,000.00', 'HSN and SAC summary', '998314', 'Mumbai Traders', self::MUMBAI, '27-Maharashtra', 'Documents issued']);
        $csv = $this->get('/gst/download/b2b?period=112026')->assertOk()->streamedContent();
        $this->assertStringContainsString(self::MUMBAI.',"Mumbai Traders",', $csv);
        $this->assertStringContainsString(',10-Nov-2026,2360,27-Maharashtra,N,,"Regular B2B",,18,2000,0', $csv);
        $this->assertStringContainsString('OE,33-"Tamil Nadu"', str_replace('"33-Tamil Nadu"', '33-"Tamil Nadu"', $this->get('/gst/download/b2cs?period=112026')->streamedContent()));
        foreach (['sales', 'b2cl', 'export', 'hsn-b2b', 'hsn-b2c', 'documents', 'purchases'] as $sheet) {
            $this->get("/gst/download/{$sheet}?period=112026")->assertOk();
        }
        $this->get('/gst/download/other')->assertNotFound();
    }

    public function test_checks_before_filing(): void
    {
        $this->bill($this->local, '1000');
        $this->bill($this->local, '1000');
        TaxInvoice::orderBy('id')->first()->delete();
        $this->bill($this->mumbai, '500');
        $invoice = TaxInvoice::latest('id')->first();
        $invoice->forceFill(['buyer' => ['gstin' => null, 'supply' => null] + $invoice->buyer])->save();
        $this->bill($this->local, '300', tax: '0', model: NonTaxInvoice::class);

        $this->assertSame(['GSTIN missing on the invoice', 'State not known', 'Invoice numbers not used', 'Non tax invoices are not in these figures'], array_column($this->november()->checks(), 'title'));
        $this->get('/gst?period=112026')->assertOk()->assertSee('Check before filing November 2026')->assertSee('₹300.00');
    }

    public function test_gst_in_an_expense_becomes_credit(): void
    {
        $this->expense(['gst_amount' => '1000'])->assertSessionHasErrors('gst_amount');
        $this->expense(['supplier_gstin' => ''])->assertSessionHasErrors('supplier_gstin');
        $this->expense(['supplier_gstin' => '27AAPFU0939F1ZX'])->assertSessionHasErrors('supplier_gstin');
        $this->expense(['supplier_gstin' => self::OURS])->assertSessionHasErrors('supplier_gstin');
        $this->expense(['supplier_gstin' => ' 27aapfu0939f1zv '])->assertSessionHasNoErrors();
        $this->expense(['gst_amount' => '', 'supplier_gstin' => ''])->assertSessionHasNoErrors();
        $this->expense(['type' => 'salary', 'paid_to' => 'Ravi', 'salary_month' => '2026-11'])->assertSessionHasNoErrors();

        $this->assertSame([1, null], [Expense::where('gst_amount', 180)->count(), Expense::firstWhere('type', 'salary')->gst_amount]);
        $this->assertSame(['taxable' => 1000.0, 'igst' => 180.0, 'cgst' => 0.0, 'sgst' => 0.0, 'tax' => 180.0], $this->november()->credit());
        $this->get('/gst/purchases?period=112026')->assertOk()->assertSee('₹180.00')->assertSee('1 other expense in this period has no GST filled in');
        $this->get('/expenses/'.Expense::where('gst_amount', 180)->sole()->uid)->assertSee('GST in it');
        $this->get('/expenses/create?type=credit_card')->assertSee('GST in the amount');
        $this->get('/expenses/create?type=salary')->assertDontSee('GST in the amount');
    }

    public function test_without_a_gstin_there_is_nothing_to_fill_in(): void
    {
        $this->branch->update(['gstin' => null]);
        $this->get('/expenses/create?type=credit_card')->assertDontSee('GST in the amount');
        $this->get('/gst')->assertOk()->assertSee('No branch files GST');
    }

    public function test_credit_is_used_the_way_gst_allows(): void
    {
        $this->bill($this->local, '10000'); // CGST and SGST 900 each
        $this->bill($this->mumbai, '1000'); // IGST 180
        $this->expense(['amount' => '11800', 'gst_amount' => '1500']); // IGST credit
        $payment = $this->november()->payment();
        $this->assertSame([0.0, 0.0, 480.0, 480.0], [$payment['cash']['igst'], $payment['cash']['cgst'], $payment['cash']['sgst'], $payment['total']]);

        $this->expense(['amount' => '11800', 'gst_amount' => '1200', 'supplier_gstin' => '33AAPFU0939F1Z2'])->assertSessionHasNoErrors(); // 600 each
        $payment = $this->november()->payment();
        $this->assertSame(0.0, $payment['total']);
        $this->assertSame(720.0, round(array_sum($payment['left']), 2)); // 2700 credit, 1980 tax

        $this->get('/gst/gstr-3b?period=112026')->assertOk()->assertSeeInOrder(['Sales with GST', '₹11,000.00', 'Credit from purchases', 'To pay in cash', 'Credit left over', '₹720.00']);
    }

    public function test_a_return_is_marked_as_filed(): void
    {
        $this->bill($this->local, '1000');
        $form = ['branch' => $this->branch->uid, 'period' => '112026', 'return' => 'GSTR-1', 'filed_on' => '2026-12-04', 'arn' => 'aa331126 123456x', 'tax_paid' => ''];
        $reminders = fn () => collect((new Dashboard(auth()->user(), Period::all(), null))->reminders())->pluck('title')->all();

        $this->get('/gst')->assertOk()->assertSee('November 2026')->assertSee('Due in 6 days')->assertSee('Not marked as filed'); // November is still due, October is late
        $this->get('/gst/filing?'.http_build_query($form))->assertOk()->assertSee('GSTR-1 for November 2026');
        $this->assertContains('GSTR-1', $reminders());

        $this->post('/gst/filing', ['filed_on' => '2026-11-30'] + $form)->assertSessionHasErrors('filed_on');
        $this->post('/gst/filing', ['filed_on' => '2026-12-06'] + $form)->assertSessionHasErrors('filed_on');
        $this->post('/gst/filing', ['arn' => '12'] + $form)->assertSessionHasErrors('arn');
        $this->post('/gst/filing', ['period' => '122026'] + $form)->assertNotFound(); // not over yet
        $this->post('/gst/filing', ['return' => 'GSTR-7'] + $form)->assertNotFound();
        $this->post('/gst/filing', $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/gst/filing', ['filed_on' => '2026-12-05'] + $form)->assertSessionHasNoErrors();

        $filing = GstFiling::sole();
        $this->assertSame(['AA331126123456X', '2026-12-05', 180.0], [$filing->arn, $filing->filed_on->format('Y-m-d'), (float) $filing->figures['tax']]);
        $this->assertNotContains('GSTR-1', $reminders());
        $this->get('/gst?period=112026')->assertSee('AA331126123456X')->assertDontSee('The figures changed');

        $this->bill($this->local, '500');
        $this->get('/gst?period=112026')->assertSee('The figures changed after GSTR-1 was filed');
        $this->delete("/gst/filing/{$filing->uid}")->assertRedirect();
        $this->assertDatabaseCount('gst_filings', 0);
    }

    public function test_branches_with_one_gstin_are_one_registration(): void
    {
        $other = Branch::factory()->create(['name' => 'Beta', 'code' => 'BET', 'gstin' => self::OURS, 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($other)->create(['proforma_code' => 'P2', 'tax_code' => 'T2', 'non_tax_code' => 'N2', 'receipt_code' => 'R2']);
        $this->assertSame(['Alpha', 'Beta'], GstRegistration::all()->sole()->branches->pluck('name')->all());

        $year = FinancialYear::whereBelongsTo($this->branch)->sole();
        FinancialYear::query()->update(['gst_filing' => 'quarterly']);
        $this->get('/gst?period=122026')->assertOk()->assertSee('PMT-06 tax payment, October')->assertSee('Oct – Dec 2026');
        $this->get('/gst/filing?'.http_build_query(['period' => '122026', 'return' => 'PMT-06 tax payment, November']))->assertOk();
        $this->get('/gst/filing?'.http_build_query(['period' => '122026', 'return' => 'GSTR-1']))->assertNotFound();

        FinancialYear::query()->update(['gst_scheme' => 'composition']);
        $this->get('/gst')->assertOk()->assertSee('CMP-08')->assertDontSee('GSTR-3B');
        $this->get('/gst/gstr-1')->assertRedirect();
    }

    public function test_the_excel_file_has_credit_sales_and_purchases(): void
    {
        $odd = $this->customer('=1+1 <Tom> & "Co"', ['gst_treatment' => 'unregistered', 'gstin' => null, 'state' => 'Tamil Nadu']);
        $this->bill($this->mumbai, '2000');
        $this->bill($odd, '1000', '2026-11-28');
        $this->bill($this->local, '7000', '2026-12-01');
        $this->expense(['paid_to' => 'Figma', 'reference' => 'INV-9']);

        $response = $this->get('/gst/excel?period=112026')->assertOk()->assertDownload('November 2026.xlsx');
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $sheets = [];

        foreach ([1, 2, 3] as $n) {
            $xml = simplexml_load_string($zip->getFromName("xl/worksheets/sheet{$n}.xml"));
            $this->assertNotFalse($xml);

            foreach ($xml->sheetData->row as $row) {
                foreach ($row->c as $c) {
                    $sheets[$n][(string) $c['r']] = (string) ($c->is->t ?? '') ?: (string) $c->v;
                }
            }
        }

        $this->assertStringContainsString('name="CREDIT"', $zip->getFromName('xl/workbook.xml'));
        $this->assertSame(['0', ''], [$sheets[1]['A4'], $sheets[1]['B6']]);
        $this->assertSame(['Zwork Technology - GST IN: '.self::OURS, '46327', '2', '3540', '3000', '360', '90', '90'], array_map(fn ($c) => $sheets[2][$c], ['A1', 'D3', 'A4', 'G4', 'H4', 'I4', 'J4', 'K4']));
        $this->assertSame(['1', '46336', 'MUMBAI TRADERS', '998314', self::MUMBAI, '2360', '2000', '360', '0', '0'], array_map(fn ($c) => $sheets[2][$c.'6'], ['A', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K']));
        $this->assertSame(['=1+1 <TOM> & "CO"', '-', ''], [$sheets[2]['D7'], $sheets[2]['F7'], $sheets[2]['B8']]);
        $this->assertSame(['1', 'INV-9', self::MUMBAI, '1180', '1000', '180'], array_map(fn ($c) => $sheets[3][$c], ['A4', 'B6', 'E6', 'F6', 'G6', 'H6']));

        $this->get('/gst')->assertSee('gst/excel');
        $this->actingAs($this->userWith('reports.ledger'))->get('/gst/excel')->assertForbidden();
    }

    public function test_permissions_and_strange_addresses(): void
    {
        $this->get('/gst?period[]=x&branch[]=y')->assertOk();
        $this->get('/gst?period=999999')->assertOk();
        $this->get('/gst/other')->assertNotFound();

        $this->actingAs($this->userWith('gst.view'))->get('/gst')->assertOk()->assertDontSee('Mark as filed');
        $this->get('/gst/filing?period=112026&return=GSTR-1')->assertForbidden();
        $this->post('/gst/filing', [])->assertForbidden();
        $this->actingAs($this->userWith('reports.ledger'))->get('/gst')->assertForbidden();
        $this->get('/gst/download/sales')->assertForbidden();
    }
}
