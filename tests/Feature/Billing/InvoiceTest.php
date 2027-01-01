<?php

namespace Tests\Feature\Billing;

use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\Role;
use App\Models\TaxInvoice;
use App\Services\Signatures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Admin\AdminTestCase;

class InvoiceTest extends AdminTestCase
{
    private Branch $branch;

    private FinancialYear $year;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-16 10:00');
        $this->branch = Branch::factory()->create(['name' => 'Alpha Branch', 'code' => 'ALP', 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        $this->year = FinancialYear::factory()->for($this->branch)->create();
        $this->customer = Party::factory()->create(['company_name' => 'Essquarre Associates', 'gst_treatment' => 'unregistered', 'gstin' => null, 'state' => 'Tamil Nadu']);
        $this->customer->branches()->sync([$this->branch->id]);
    }

    /** The lines of the sample tax invoice. */
    private function input(array $change = []): array
    {
        $line = fn (string $what, string $rate) => ['description' => $what, 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Y', 'rate' => $rate, 'tax_rate' => '18'];

        return $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => '2026-11-16',
            'items' => [$line('Domain - essquarre.com', '1516.44'), $line('Business Web Hosting - Server', '1397.81'), $line('AMC (Annual Maintenance Contract)', '1000')],
        ];
    }

    private function make(string $model = TaxInvoice::class, array $change = []): Invoice
    {
        $this->post('/'.$model::MODULE, $this->input($change))->assertSessionHasNoErrors()->assertRedirect();

        return $model::latest('id')->first();
    }

    public function test_a_tax_invoice_like_the_sample(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/tax-invoices/create')->assertOk()->assertDontSee('First number')->assertSee('<option value="18" selected>18%</option>', false)->assertDontSee('Without GST');

        // Turning GST off is not possible, whatever the browser sends.
        $invoice = $this->make(change: ['with_tax' => 0, 'due_date' => '2026-12-01']);
        $this->assertSame('ZW-2627-1126-001', $invoice->number);
        $this->assertSame(['3914.25', '704.56', '0.19', '4619.00'], [$invoice->amount, $invoice->tax, $invoice->round_off, $invoice->net]);

        $this->get("/tax-invoices/{$invoice->uid}")->assertOk()
            ->assertSeeInOrder(['Tax Invoice', 'ZW-2627-1126-001', '16 Nov 2026', 'Due date', '01 Dec 2026', '₹4,619.00', 'Place of supply: Tamil Nadu (33)', 'HSN/SAC', 'Qty', 'Unit cost', 'Amount', '998314', '₹1,516.44', '₹1,516.44', 'Four Thousand Six Hundred Nineteen Rupees Only', 'Subtotal', '₹3,914.25', 'CGST 9%', '₹352.28', 'SGST 9%', '₹352.28', 'Round off', '₹0.19', '₹4,619.00'], false);

        $this->assertSame('ZW-2627-1126-002', $this->make()->number);

        // With different rates every line shows its own.
        $items = $this->input()['items'];
        $items[1]['tax_rate'] = '5';
        $mixed = $this->make(change: ['items' => $items]);
        $this->get("/tax-invoices/{$mixed->uid}")->assertSee('<small>GST 5%</small>', false)->assertSee('<small>GST 18%</small>', false)->assertDontSee('CGST 9%');
    }

    public function test_a_non_tax_invoice_like_the_sample(): void
    {
        $this->actingAs($this->superAdmin());
        $item = ['description' => 'Google Business Profile - Ownership Recovery', 'hsn' => '998314', 'quantity' => '1', 'unit' => 'Nos', 'rate' => '3999', 'tax_rate' => '18'];
        $tax = $this->make();
        $invoice = $this->make(NonTaxInvoice::class, ['with_tax' => 1, 'items' => [$item]]);

        $this->assertSame(['NT-2627-1126-001', '0.00', '3999.00'], [$invoice->number, $invoice->tax, $invoice->net]);
        $this->assertNull($invoice->items[0]->hsn);
        $this->get("/non-tax-invoices/{$invoice->uid}")->assertOk()
            ->assertSeeInOrder(['Non Tax Invoice', 'NT-2627-1126-001', 'Subtotal', '₹3,999.00'], false)
            ->assertDontSee('HSN/SAC')->assertDontSee('GSTIN:')->assertDontSee('Place of supply');

        // The two types share a table, but not each other's pages.
        $this->get("/non-tax-invoices/{$tax->uid}")->assertNotFound();
        $this->get("/tax-invoices/{$invoice->uid}")->assertNotFound();
        $this->get('/tax-invoices')->assertOk()->assertSee($tax->number)->assertDontSee($invoice->number);
        $this->get('/non-tax-invoices')->assertOk()->assertSee($invoice->number)->assertDontSee($tax->number);
    }

    public function test_a_tax_invoice_needs_gst_and_hsn(): void
    {
        $this->actingAs($this->superAdmin());
        $items = $this->input()['items'];
        $items[1]['hsn'] = '';
        $this->post('/tax-invoices', $this->input(['items' => $items]))->assertSessionHasErrors('items.1.hsn');

        $this->year->update(['files_gst' => false]);
        $this->get('/tax-invoices/create')->assertRedirect('/tax-invoices')->assertSessionHas('warning');
        $this->post('/tax-invoices', $this->input())->assertSessionHasErrors('invoice_date');
        $this->get('/non-tax-invoices/create')->assertOk();
        $this->assertSame(0, TaxInvoice::count());
    }

    public function test_invoices_are_cancelled_or_deleted(): void
    {
        $this->actingAs($this->superAdmin());
        $tax = $this->make();
        $this->get('/tax-invoices')->assertOk()->assertSee("Delete {$tax->number}")->assertSee('cancel it instead')->assertSee("/tax-invoices/{$tax->uid}?download=pdf")->assertSee("/tax-invoices/{$tax->uid}?print=1");
        $this->patch("/tax-invoices/{$tax->uid}/cancel")->assertSessionHas('success');
        $this->assertSame('cancelled', $tax->fresh()->status());
        $this->assertSame('ZW-2627-1126-002', $this->make()->number);

        // With different rates every line shows its own.
        $items = $this->input()['items'];
        $items[1]['tax_rate'] = '5';
        $mixed = $this->make(change: ['items' => $items]);
        $this->get("/tax-invoices/{$mixed->uid}")->assertSee('<small>GST 5%</small>', false)->assertSee('<small>GST 18%</small>', false)->assertDontSee('CGST 9%');

        $plain = $this->make(NonTaxInvoice::class);
        $this->delete("/non-tax-invoices/{$plain->uid}")->assertRedirect('/non-tax-invoices');
        $this->assertSoftDeleted($plain);
        $this->assertSame('NT-2627-1126-002', $this->make(NonTaxInvoice::class)->number);

        $this->delete("/tax-invoices/{$mixed->uid}")->assertRedirect('/tax-invoices');
        $this->assertSoftDeleted($mixed);
        $this->assertSame('ZW-2627-1126-004', $this->make()->number); // never used twice
    }

    public function test_a_closed_year_stays_as_it_is(): void
    {
        $this->actingAs($this->superAdmin());
        $plain = $this->make(NonTaxInvoice::class);
        $this->year->forceFill(['closed_at' => now()])->save();
        $url = "/non-tax-invoices/{$plain->uid}";

        $this->get("{$url}/edit")->assertRedirect($url);
        $this->put($url, $this->input())->assertSessionHas('warning');
        $this->patch("{$url}/cancel")->assertSessionHas('warning');
        $this->delete($url)->assertSessionHas('warning');
        $this->assertNull($plain->fresh()->cancelled_at);
        $this->assertNotSoftDeleted($plain);
    }

    public function test_an_invoice_holds_its_code_year_and_customer(): void
    {
        $this->actingAs($this->superAdmin());
        $this->make();
        $url = "/admin/financial-years/{$this->year->uid}";
        $year = ['code' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'files_gst' => 1, 'gst_scheme' => 'regular', 'gst_filing' => 'monthly', 'proforma_code' => 'PI', 'tax_code' => 'ZW', 'non_tax_code' => 'NT', 'receipt_code' => 'PR'];

        $this->put($url, ['tax_code' => 'TX'] + $year)->assertSessionHasErrors('tax_code');
        $this->put($url, ['files_gst' => 0, 'non_tax_code' => 'ZW', 'tax_code' => null] + $year)->assertSessionHasErrors('non_tax_code');
        $this->put($url, ['proforma_code' => 'PX', 'non_tax_code' => 'NX'] + $year)->assertSessionHasNoErrors();
        $this->delete($url)->assertSessionHas('warning');
        $this->delete("/customers/{$this->customer->uid}")->assertSessionHas('warning');
        $this->assertNotSoftDeleted($this->customer);
    }

    public function test_the_customer_page_keeps_invoices_inside(): void
    {
        $this->actingAs($this->superAdmin());
        $other = Party::factory()->create();

        foreach ([TaxInvoice::class, NonTaxInvoice::class] as $model) {
            $base = "/customers/{$this->customer->uid}/".$model::TAB;
            $this->get("{$base}/create")->assertOk()->assertSee($this->customer->code())->assertSee('action="'.url($base).'"', false);
            $this->post($base, $this->input())->assertSessionHasNoErrors();
            $invoice = $model::sole();
            $this->get($base)->assertOk()->assertSee(url("{$base}/{$invoice->uid}"), false);
            $this->get("{$base}/{$invoice->uid}")->assertOk()->assertSee('All '.strtolower($model::LABEL).'s');
            $this->put("{$base}/{$invoice->uid}", $this->input())->assertRedirect("{$base}/{$invoice->uid}");
            $this->get("/customers/{$other->uid}/".$model::TAB."/{$invoice->uid}")->assertNotFound();
        }

        // 4,619.00 with GST and 3,914.00 without
        $this->get("/customers/{$this->customer->uid}")->assertOk()->assertSee('₹8,533.00');
    }

    private function proforma(array $change = []): Proforma
    {
        $this->post('/proformas', $this->input($change + ['with_tax' => 1, 'discount' => '100', 'message' => 'Thank you.', 'notes' => 'Call first']))->assertSessionHasNoErrors();

        return Proforma::latest('id')->first();
    }

    public function test_a_proforma_becomes_an_invoice(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->proforma();
        $url = "/proformas/{$proforma->uid}";
        $from = ['from' => $proforma->uid];

        $this->get($url)->assertSee(url("/tax-invoices/create?from={$proforma->uid}"))->assertSee(url("/non-tax-invoices/create?from={$proforma->uid}"));
        $this->get("/tax-invoices/create?from={$proforma->uid}")->assertOk()->assertSee("Copied from {$proforma->number}")
            ->assertSee('Domain - essquarre.com')->assertSee('1516.44')->assertSee('Thank you.')->assertSee('Call first')->assertSee('value="100"', false);

        $other = Party::factory()->create();
        $other->branches()->sync([$this->branch->id]);
        $this->post('/tax-invoices', $this->input($from + ['customer' => $other->uid]))->assertSessionHasErrors('customer');

        $invoice = $this->make(change: $from);
        $this->assertTrue($invoice->proforma->is($proforma));
        $this->get("/tax-invoices/{$invoice->uid}")->assertSee('Made from')->assertSee($proforma->number);
        $this->get($url)->assertSee('Invoiced')->assertSee(url("/tax-invoices/{$invoice->uid}"))->assertDontSee('?from=');
        $this->get('/proformas')->assertSee('Invoiced')->assertDontSee("Edit {$proforma->number}");

        // Only once, and the proforma stays as it was.
        $this->get("/non-tax-invoices/create?from={$proforma->uid}")->assertRedirect($url)->assertSessionHas('warning');
        $this->post('/non-tax-invoices', $this->input($from))->assertRedirect($url);
        $this->put($url, $this->input(['with_tax' => 1]))->assertSessionHas('warning');
        $this->patch("{$url}/cancel")->assertSessionHas('warning');
        $this->delete($url)->assertSessionHas('warning');
        $this->assertSame('invoiced', $proforma->fresh()->status());

        // Cancelling the invoice frees it; then the old invoice can't come back beside the new one.
        $this->patch("/tax-invoices/{$invoice->uid}/cancel");
        $this->assertSame('open', $proforma->fresh()->status());
        $this->make(NonTaxInvoice::class, $from);
        $this->patch("/tax-invoices/{$invoice->uid}/restore")->assertSessionHas('warning');
        $this->assertNotNull($invoice->fresh()->cancelled_at);
    }

    public function test_converting_adds_gst_and_respects_branch_customer_and_rights(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->proforma(['with_tax' => 0]);
        $create = "/tax-invoices/create?from={$proforma->uid}";
        $this->get($create)->assertOk()->assertSee('GST is now added')->assertSee('value="998313"', false);

        $inside = "/customers/{$this->customer->uid}";
        $this->get("{$inside}/proforma-invoices/{$proforma->uid}")->assertSee(url("{$inside}/tax-invoices/create?from={$proforma->uid}"));
        $this->get("{$inside}/tax-invoices/create?from={$proforma->uid}")->assertOk();
        $other = Party::factory()->create();
        $other->branches()->sync([$this->branch->id]);
        $this->get("/customers/{$other->uid}/tax-invoices/create?from={$proforma->uid}")->assertNotFound();

        $this->year->update(['files_gst' => false]);
        $this->get("/proformas/{$proforma->uid}")->assertSee('no GST here')->assertDontSee(url('/tax-invoices/create'));
        $this->year->update(['files_gst' => true]);

        $this->patch("/proformas/{$proforma->uid}/cancel");
        $this->get($create)->assertRedirect("/proformas/{$proforma->uid}");

        $this->actingAs($this->userWith('tax-invoices.view', 'tax-invoices.create'))->get($create)->assertForbidden();
        $this->actingAs($this->userWith('proformas.view'))->get("/proformas/{$proforma->uid}")->assertOk()->assertDontSee('Convert');
    }

    public function test_permissions_are_enforced(): void
    {
        $this->get('/tax-invoices')->assertRedirect('/login');
        $tax = $this->actingAs($this->superAdmin())->make();

        $this->actingAs($this->userWith('proformas.view', 'customers.view', 'non-tax-invoices.view'))->get('/tax-invoices')->assertForbidden();
        $this->get("/customers/{$this->customer->uid}/tax-invoices")->assertForbidden();
        $this->get("/customers/{$this->customer->uid}")->assertOk()->assertDontSee('₹4,619.00');
        $this->get('/non-tax-invoices')->assertOk()->assertDontSee('New non tax invoice');
        $this->get('/non-tax-invoices/create')->assertForbidden();

        $this->actingAs($this->userWith('tax-invoices.view'))->get("/tax-invoices/{$tax->uid}")->assertOk()->assertDontSee('Cancel this invoice');
        $this->patch("/tax-invoices/{$tax->uid}/cancel")->assertForbidden();
        $this->assertTrue(Role::findByName('Accountant')->hasPermissionTo('tax-invoices.create'));
    }

    public function test_the_project_code_runs_through_both_types_and_all_branches(): void
    {
        $this->actingAs($this->superAdmin());
        $other = Branch::factory()->create(['name' => 'Beta Branch', 'code' => 'BET', 'gstin' => null]);
        $year = FinancialYear::factory()->for($other)->create(['proforma_code' => 'P2', 'tax_code' => 'T2', 'non_tax_code' => 'N2', 'receipt_code' => 'R2']);
        $code = fn (Invoice $invoice) => [$invoice->projectCode(), $invoice->number];

        $this->assertSame(['NOV01', 'ZW-2627-1126-001'], $code($this->make()));
        $this->assertSame(['NOV02', 'ZW-2627-1126-002'], $code($this->make()));
        $first = $this->make(NonTaxInvoice::class);
        $this->assertSame('NOV03', $first->projectCode());

        // Another branch goes on with the same count.
        $beta = $first->replicate(['uid', 'project_number'])->forceFill(['branch_id' => $other->id, 'financial_year_id' => $year->id, 'number' => 'N2-2627-1126-001']);
        $beta->save();
        $this->assertSame('NOV04', $beta->projectCode());

        // A deleted invoice's code is not given out again; a cancelled one keeps its own.
        $this->delete("/non-tax-invoices/{$first->uid}")->assertSessionHasNoErrors();
        $this->patch('/tax-invoices/'.TaxInvoice::first()->uid.'/cancel');
        $this->assertSame(['NOV05', 'ZW-2627-1126-003'], $code($this->make()));

        // Every month starts at 01.
        $this->travelTo('2026-12-01 10:00');
        $december = $this->make(change: ['invoice_date' => '2026-12-01']);
        $this->assertSame(['DEC01', 'ZW-2627-1226-001'], $code($december));

        $this->get('/tax-invoices?period=all')->assertSeeInOrder(['Project code', 'ZW-2627-1226-001', 'DEC01', 'ZW-2627-1126-003', 'NOV05']);
        $this->get('/tax-invoices?period=all&q=nov05')->assertSee('ZW-2627-1126-003')->assertDontSee('ZW-2627-1126-002')->assertDontSee('ZW-2627-1226-001');
        $this->get("/tax-invoices/{$december->uid}")->assertSeeInOrder(['Summary', 'Project code', 'DEC01']);
    }

    public function test_a_branch_prints_its_signature(): void
    {
        Storage::fake('local');
        $this->actingAs($this->superAdmin());
        $url = "/admin/branches/{$this->branch->uid}";
        $branch = $this->branch->only(['name', 'code', 'gstin', 'state']) + ['files_gst' => 1, 'is_active' => 1];
        $before = $this->make();

        $this->put($url, $branch + ['signature' => UploadedFile::fake()->create('sign.pdf', 10, 'application/pdf')])->assertSessionHasErrors('signature');
        $this->put($url, $branch + ['signature' => UploadedFile::fake()->image('sign.png', 1600, 500)])->assertSessionHasNoErrors();
        $name = $this->branch->fresh()->signature;
        $this->assertSame([800, 250], array_slice(getimagesizefromstring(Storage::disk('local')->get("signatures/{$name}")), 0, 2));

        // Saving the branch again keeps it, and only invoices made from now on have it.
        $this->put($url, $branch)->assertSessionHasNoErrors();
        $this->assertSame($name, $this->branch->fresh()->signature);
        $this->get("{$url}/edit")->assertOk()->assertSee('Current signature');
        $this->app->forgetScopedInstances(); // a real request looks the branch up again; this and another controller do the same here
        $after = $this->make(NonTaxInvoice::class);
        $this->get("/tax-invoices/{$before->uid}")->assertSee('This is a computer generated invoice, no signature required.')->assertDontSee('Authorised signatory')->assertDontSee('Signature for');
        $this->get("/non-tax-invoices/{$after->uid}")->assertSee('data:image/png;base64', false)->assertSee('Signature for');

        $this->put($url, $branch + ['remove_signature' => 1]);
        $this->assertNull($this->branch->fresh()->signature);
        $this->assertNotNull(app(Signatures::class)->dataUri($name));
    }
}
