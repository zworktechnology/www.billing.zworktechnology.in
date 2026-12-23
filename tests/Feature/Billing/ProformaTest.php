<?php

namespace Tests\Feature\Billing;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\Role;
use App\Models\User;
use App\Support\AmountInWords;
use App\Support\InvoiceMath;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Admin\AdminTestCase;

class ProformaTest extends AdminTestCase
{
    private Branch $branch;

    private FinancialYear $year;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00');
        $this->branch = Branch::factory()->create(['name' => 'Alpha Branch', 'code' => 'ALP', 'gstin' => '33DOKPR5517E1ZV', 'city' => 'Tiruchirappalli', 'phone' => '8098565686']);
        $this->year = FinancialYear::factory()->for($this->branch)->create();
        $this->customer = $this->customer(['company_name' => 'BNI Q Chapter']);
    }

    private function customer(array $change = []): Party
    {
        $party = Party::factory()->create($change);
        $party->branches()->sync([$this->branch->id]);

        return $party;
    }

    private function bank(): BankAccount
    {
        $account = BankAccount::factory()->create(['account_number' => '123456789012', 'upi_id' => 'zwork@bank', 'opening_date' => '2026-04-01']);
        $account->branches()->sync([$this->branch->id]);

        return $account;
    }

    /** The three lines of the sample invoice. */
    private function input(array $change = []): array
    {
        $line = fn (string $what, string $rate) => ['description' => $what, 'hsn' => '998313', 'quantity' => '15', 'unit' => 'D', 'rate' => $rate, 'tax_rate' => '18'];

        return $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => '2026-12-22', 'with_tax' => 1,
            'items' => [$line('Meta Ads (₹ 400 Per Day)', '400'), $line('Service Cost', '165.20'), $line('CRM & Whatsapp', '23.60')],
            'discount' => '3,341.76', 'message' => 'Thank you.',
        ];
    }

    private function make(array $change = []): Proforma
    {
        $this->post('/proformas', $this->input($change))->assertSessionHasNoErrors()->assertRedirect();

        return Proforma::latest('id')->first();
    }

    public function test_permissions_are_enforced(): void
    {
        $this->get('/proformas')->assertRedirect('/login');
        $proforma = $this->actingAs($this->superAdmin())->make();
        $url = "/proformas/{$proforma->uid}";

        $this->actingAs(User::factory()->create())->get('/proformas')->assertForbidden();
        $this->actingAs($this->userWith('proformas.view'));
        $this->get('/proformas')->assertOk()->assertSee($proforma->number)->assertDontSee('New proforma');
        $this->get($url)->assertOk()->assertDontSee('Cancel this invoice');
        $this->get('/proformas/create')->assertForbidden();
        $this->post('/proformas', $this->input())->assertForbidden();
        $this->get("{$url}/edit")->assertForbidden();
        $this->put($url, $this->input())->assertForbidden();
        $this->patch("{$url}/cancel")->assertForbidden();
        $this->patch("{$url}/restore")->assertForbidden();
        $this->delete($url)->assertForbidden();
        $this->assertTrue(Role::findByName('Accountant')->hasPermissionTo('proformas.create'));
        $this->assertFalse(Role::findByName('Accountant')->hasPermissionTo('proformas.delete'));
    }

    public function test_the_sample_invoice_with_gst(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/proformas/create')->assertOk()->assertSee('BNI Q Chapter');
        $proforma = $this->make(['bank_account' => $this->bank()->uid]);

        $this->assertSame('PI-2627-1226-001', $proforma->number);
        $this->assertSame(['8832.00', '1589.76', '3341.76', '0.00', '7080.00'], [$proforma->amount, $proforma->tax, $proforma->discount, $proforma->round_off, $proforma->net]);
        $this->assertSame(['CGST' => 794.88, 'SGST' => 794.88], $proforma->taxes());

        $this->get("/proformas/{$proforma->uid}")->assertOk()
            ->assertSee('M/s. BNI Q Chapter')->assertSee('M/s. Zwork Technology')->assertSee('GSTIN: 33DOKPR5517E1ZV')->assertDontSee('PAN:')->assertSee('15 D')
            ->assertSee('₹8,832.00')->assertDontSee('data-blank-row')->assertSee('Seven Thousand Eighty Rupees Only')->assertSeeInOrder(['CGST 9%', '₹794.88', 'SGST 9%', '₹794.88', 'Discount', '-₹3,341.76', '₹7,080.00'])
            ->assertSee('123456789012')->assertSee('UPI QR code');
        // Bank details are not readable in the database.
        $this->assertStringNotContainsString('123456789012', DB::table('proformas')->value('payment'));
    }

    public function test_without_gst_has_no_tax_and_no_gstin(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->make(['with_tax' => 0, 'discount' => '']);

        $this->assertSame(['8832.00', '0.00', '8832.00'], [$proforma->amount, $proforma->tax, $proforma->net]);
        $this->assertSame([null, '0.00'], [$proforma->items[0]->hsn, $proforma->items[0]->tax_rate]);
        $this->get("/proformas/{$proforma->uid}")->assertDontSee('GSTIN:')->assertDontSee('HSN/SAC</th>')->assertDontSee('998313')->assertSee('₹8,832.00');

        $this->get('/proformas?type=non-tax')->assertSee($proforma->number);
        $this->get('/proformas?type=tax')->assertDontSee($proforma->number);
    }

    public function test_a_branch_without_gst_can_only_make_them_without(): void
    {
        $this->actingAs($this->superAdmin());
        $this->year->update(['files_gst' => false]);

        $this->get('/proformas/create')->assertOk()->assertSee("can't charge GST");
        $this->post('/proformas', $this->input())->assertSessionHasErrors('with_tax');
        $this->make(['with_tax' => 0]);

        $this->year->update(['files_gst' => true, 'gst_scheme' => 'composition']);
        $this->post('/proformas', $this->input())->assertSessionHasErrors('with_tax');
    }

    public function test_another_state_pays_igst(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->make(['customer' => $this->customer(['state' => 'Kerala'])->uid]);
        $this->assertTrue($proforma->interstate);
        $this->assertSame(['IGST' => 1589.76], $proforma->taxes());

        // The branch's GSTIN decides, even when its state was typed wrongly.
        $this->branch->update(['state' => 'India']);
        $this->assertFalse($this->make()->interstate);
        $this->assertTrue($this->make(['customer' => $this->customer(['gst_treatment' => 'sez'])->uid])->interstate);
    }

    public function test_numbers_count_by_month_and_are_never_used_twice(): void
    {
        $this->actingAs($this->superAdmin());
        $this->assertSame('PI-2627-1226-001', $this->make()->number);
        $second = $this->make();
        $this->assertSame('PI-2627-1226-002', $second->number);
        $this->assertSame('PI-2627-1126-001', $this->make(['invoice_date' => '2026-11-26'])->number);

        $this->delete("/proformas/{$second->uid}")->assertSessionHas('success');
        $this->assertSame('PI-2627-1226-003', $this->make()->number);
        $this->get("/proformas/{$second->uid}")->assertNotFound();
    }

    public function test_what_is_typed_is_checked(): void
    {
        $this->actingAs($this->superAdmin());
        $bad = fn (array $change, string $field) => $this->post('/proformas', $this->input($change))->assertSessionHasErrors($field);
        $line = $this->input()['items'][0];

        $bad(['customer' => ''], 'customer');
        $bad(['customer' => Party::factory()->create()->uid], 'customer'); // not in this branch
        $bad(['customer' => $this->customer(['type' => 'vendor'])->uid], 'customer');
        $bad(['invoice_date' => '2026-12-23'], 'invoice_date');
        $bad(['invoice_date' => '2026-03-31'], 'invoice_date'); // no such year yet
        $bad(['valid_until' => '2026-12-01'], 'valid_until');
        $bad(['items' => []], 'items');
        $bad(['items' => [['description' => '', 'rate' => '']]], 'items');
        $bad(['items' => [3 => ['description' => ''] + $line]], 'items.3.description');
        $bad(['items' => [['hsn' => '12345'] + $line]], 'items.0.hsn');
        $bad(['items' => [['quantity' => '0'] + $line]], 'items.0.quantity');
        $bad(['items' => [['rate' => '-1'] + $line]], 'items.0.rate');
        $bad(['items' => [['tax_rate' => '17'] + $line]], 'items.0.tax_rate');
        $bad(['items' => [['quantity' => '99999.99', 'rate' => '99999999.99'] + $line]], 'items');
        $bad(['discount' => '10422.50'], 'discount');
        $bad(['discount' => '10421.76'], 'discount');
        $bad(['discount' => '', 'items' => [['rate' => '0'] + $this->input()['items'][0]]], 'items');
        $bad(['bank_account' => BankAccount::factory()->create()->uid], 'bank_account');
        $this->assertSame(0, Proforma::count());

        $this->post('/proformas', $this->input(['branch' => 'other']))->assertSessionHas('warning');
        $this->year->forceFill(['closed_at' => now()])->save();
        $bad([], 'invoice_date');
        $this->get('/proformas/create')->assertRedirect('/proformas');
    }

    public function test_editing_keeps_the_number_and_replaces_the_lines(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->make();
        $url = "/proformas/{$proforma->uid}";
        $line = ['description' => 'Domain', 'hsn' => '998315', 'quantity' => '1', 'unit' => 'Y', 'rate' => '999.50', 'tax_rate' => '18'];

        $this->get("{$url}/edit")->assertOk()->assertSee('Service Cost');
        $this->put($url, $this->input(['invoice_date' => '2026-11-30']))->assertSessionHasErrors('invoice_date');
        $this->put($url, $this->input(['invoice_date' => '2026-12-01', 'items' => [$line], 'discount' => '']))->assertSessionHasNoErrors();

        $proforma->refresh();
        $this->assertSame('PI-2627-1226-001', $proforma->number);
        // 999.50 + 89.96 + 89.96 = 1179.42, rounded to 1179.
        $this->assertSame(['179.92', '-0.42', '1179.00', 1], [$proforma->tax, $proforma->round_off, $proforma->net, $proforma->items()->count()]);
    }

    public function test_an_invoice_does_not_change_when_the_customer_or_branch_does(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->make();
        $this->customer->update(['company_name' => 'New Name']);
        $this->branch->update(['gstin' => null]);

        $this->get("/proformas/{$proforma->uid}")->assertSee('M/s. BNI Q Chapter')->assertSee('GSTIN: 33DOKPR5517E1ZV');
    }

    public function test_the_customer_page_keeps_everything_inside_it(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $tab = "/customers/{$this->customer->uid}/proforma-invoices";

        $this->get("{$tab}/create")->assertOk()->assertSee('action="'.url($tab).'"', false)->assertSee('BNI Q Chapter')->assertSee('Payment Receipt');
        $this->post($tab, $this->input())->assertSessionHasNoErrors();
        $proforma = Proforma::sole();
        $page = "{$tab}/{$proforma->uid}";

        $this->get($tab)->assertSee(url($page))->assertSee(url("{$page}/edit"))->assertDontSee(url("/proformas/{$proforma->uid}"));
        $this->get($page)->assertOk()->assertSee('Payment Receipt')->assertSee('Original for recipient')->assertSee(url("{$page}/cancel"))->assertDontSee(url("/proformas/{$proforma->uid}"));
        $this->get("{$page}/edit")->assertOk()->assertSee('action="'.url($page).'"', false);
        $this->put($page, $this->input(['discount' => '']))->assertSessionHasNoErrors()->assertRedirect($page);
        $this->patch("{$page}/cancel")->assertRedirect($page);
        $this->get("{$page}/edit")->assertRedirect($page); // cancelled
        $this->patch("{$page}/restore")->assertRedirect($page);

        // The Proforma invoices menu still has its own pages.
        $this->get('/proformas')->assertSee(url("/proformas/{$proforma->uid}"))->assertDontSee(url($page));

        // Only this customer's invoices, and only for people who may see customers.
        $other = $this->customer();
        $this->get("/customers/{$other->uid}/proforma-invoices/{$proforma->uid}")->assertNotFound();
        $this->put($page, $this->input(['customer' => $other->uid]))->assertSessionHasErrors('customer');
        $this->get('/customers/'.Party::factory()->create()->uid.'/proforma-invoices/create')->assertRedirect()->assertSessionHas('warning'); // not in this branch
        $this->actingAs($this->userWith('proformas.view'))->get($page)->assertForbidden();
        $this->actingAs($this->userWith('customers.view'))->get($page)->assertForbidden();

        $this->actingAs($admin)->delete($page)->assertRedirect($tab);
    }

    public function test_cancel_and_open_again(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->make(['bank_account' => $this->bank()->uid]);
        $url = "/proformas/{$proforma->uid}";

        $this->patch("{$url}/cancel")->assertSessionHas('success');
        $this->get($url)->assertSee('paper__cancelled')->assertDontSee('UPI QR code');
        $this->get("{$url}/edit")->assertRedirect($url);
        $this->put($url, $this->input())->assertSessionHas('warning');

        $this->patch("{$url}/restore")->assertSessionHas('success');
        $this->assertSame('open', $proforma->fresh()->status());
        $proforma->update(['valid_until' => '2026-12-21']);
        $this->assertSame('expired', $proforma->fresh()->status());
    }

    public function test_what_an_invoice_uses_cannot_be_removed(): void
    {
        $this->actingAs($this->superAdmin());
        $proforma = $this->make();
        $this->get("/customers/{$this->customer->uid}/proforma-invoices")->assertOk()->assertSee($proforma->number);
        $this->get("/proformas/{$proforma->uid}")->assertOk()->assertSeeInOrder(['data-format="pdf"', 'data-format="jpg"', 'data-format="png"', 'data-print='], false);

        $this->delete("/customers/{$this->customer->uid}")->assertSessionHas('warning');
        $this->assertNotSoftDeleted($this->customer);

        // Even a deleted invoice still holds its number.
        $this->delete("/proformas/{$proforma->uid}");
        $url = "/admin/financial-years/{$this->year->uid}";
        $this->delete($url)->assertSessionHas('warning');
        $year = ['code' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'files_gst' => 1, 'gst_scheme' => 'regular', 'gst_filing' => 'monthly', 'proforma_code' => 'PI', 'tax_code' => 'ZW', 'non_tax_code' => 'NT', 'receipt_code' => 'PR'];
        $this->put($url, ['proforma_code' => 'PX', 'starts_on' => '2026-12-25'] + $year)->assertSessionHasErrors(['proforma_code', 'starts_on']);
        $this->put($url, ['receipt_code' => 'RP'] + $year)->assertSessionHasNoErrors();
    }

    public function test_sums_and_words(): void
    {
        $this->assertSame(['amount' => 1, 'tax' => 0], InvoiceMath::line('0.01', '1', '18', false));
        $this->assertSame(-50, InvoiceMath::total([['amount' => 1050, 'tax' => 0]], 0)['round_off'] * -1);
        $this->assertSame(['-0.42', '7080.00'], [InvoiceMath::rupees(-42), InvoiceMath::rupees(708000)]);

        $this->assertSame('Zero', AmountInWords::of(0));
        $this->assertSame('Fifteen Thousand Six Hundred Thirty Three', AmountInWords::of(15633));
        $this->assertSame('Twelve Crore Thirty Four Lakh Fifty Six Thousand Seven Hundred Eighty Nine', AmountInWords::of(123456789));
        $this->assertSame('One Lakh', AmountInWords::of(100000));
    }

    public function test_values_locked_with_a_lost_key_can_be_repaired(): void
    {
        Storage::fake('local');
        $this->actingAs($this->superAdmin());
        $bank = $this->bank();
        $good = $this->customer(['bank_account' => '998877665544']);
        $this->post('/proformas', $this->input(['bank_account' => $bank->uid]))->assertRedirect();
        $proforma = Proforma::sole();
        $old = new Encrypter(random_bytes(32), 'AES-256-CBC');
        DB::table('bank_accounts')->update(['account_number' => $old->encryptString('123456789012')]);
        DB::table('proformas')->update(['payment' => $locked = $old->encryptString('{}')]);

        $this->artisan('app:locked-values')->expectsOutputToContain('Nothing was changed')->assertSuccessful();
        $this->artisan('app:locked-values --repair')->expectsQuestion("Account number of \"{$bank->name}\" (Enter to leave it empty)", '111122223333')
            ->expectsConfirmation('Replace these locked values now? A copy of them is saved first.', 'no')->assertSuccessful();
        $this->assertSame($locked, DB::table('proformas')->value('payment'));

        $this->artisan('app:locked-values --repair')->expectsQuestion("Account number of \"{$bank->name}\" (Enter to leave it empty)", '111122223333')
            ->expectsConfirmation('Replace these locked values now? A copy of them is saved first.', 'yes')->assertSuccessful();

        $this->get("/proformas/{$proforma->uid}")->assertOk()->assertSee('111122223333')->assertSee('zwork@bank');
        $this->get("/banks/{$bank->uid}")->assertOk();
        $this->assertSame('998877665544', $good->fresh()->bank_account);
        $this->assertStringContainsString(substr($locked, 0, 40), Storage::disk('local')->get(Storage::disk('local')->files('backups')[0]));
        $this->artisan('app:locked-values')->expectsOutputToContain('Nothing is locked.')->assertSuccessful();
    }
}
