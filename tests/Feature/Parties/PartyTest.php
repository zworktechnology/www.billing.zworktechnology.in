<?php

namespace Tests\Feature\Parties;

use App\Models\Branch;
use App\Models\Party;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminTestCase;

class PartyTest extends AdminTestCase
{
    private const GSTIN = '27AAPFU0939F1ZV'; // Maharashtra

    private Branch $alpha;

    private Branch $beta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = Branch::factory()->create(['name' => 'Alpha Branch', 'code' => 'ALP']);
        $this->beta = Branch::factory()->create(['name' => 'Beta Branch', 'code' => 'BET']);
    }

    private function input(array $change = []): array
    {
        return $change + [
            'kind' => 'business', 'name' => 'Asha Raman', 'mobile' => '+91 98765 43210', 'email' => '', 'company_name' => 'Asha Traders',
            'gst_treatment' => 'unregistered', 'state' => 'Tamil Nadu', 'payment_days' => 15, 'is_active' => 1,
            'branches' => [$this->alpha->uid],
        ];
    }

    public function test_permissions_are_enforced_separately(): void
    {
        $customer = Party::factory()->create();
        $customer->branches()->attach($this->alpha);

        $this->get('/customers')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/customers')->assertForbidden();

        $this->actingAs($this->userWith('customers.view'))->get('/customers')->assertOk()->assertSee($customer->company_name)->assertDontSee('New customer');
        $this->get("/customers/{$customer->uid}")->assertOk();
        $this->get('/vendors')->assertForbidden();
        $this->get('/customers/create')->assertForbidden();
        $this->post('/customers', $this->input())->assertForbidden();
        $this->put("/customers/{$customer->uid}", $this->input())->assertForbidden();
        $this->delete("/customers/{$customer->uid}")->assertForbidden();

        $this->assertTrue(Role::findByName('Accountant')->hasPermissionTo('vendors.create'));
        $this->assertFalse(Role::findByName('Accountant')->hasPermissionTo('vendors.delete'));
    }

    public function test_add_a_customer_for_one_branch(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/customers/create')->assertOk()->assertSeeInOrder(['Personal info', 'Business info', 'Billing address', 'Payment', 'Branches', 'Other info'])->assertDontSee('Bank details')->assertDontSee('All customers');

        $this->post('/customers', $this->input([
            'gst_treatment' => 'regular', 'gstin' => ' 27aapfu0939f1zv', 'state' => '', 'pan' => 'WRONG', 'credit_limit' => '₹1,50,000', 'website' => 'asha.test',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $party = Party::sole();
        $this->assertSame(['customer', 'CUS-0001', '9876543210', self::GSTIN, 'AAPFU0939F', 'Maharashtra', '150000.00', 'https://asha.test'],
            [$party->type, $party->code(), $party->mobile, $party->gstin, $party->pan, $party->state, $party->credit_limit, $party->website]);
        $this->assertSame([$this->alpha->id], $party->branches->modelKeys());
        $this->get("/customers/{$party->uid}")->assertOk()->assertSee('₹1,50,000.00')->assertSee('Alpha Branch')->assertDontSee('Beta Branch</dt>', false);
        $this->assertDatabaseHas('auth_logs', ['event' => 'customer.created']);
    }

    public function test_branches_can_be_changed_between_one_and_several(): void
    {
        $this->actingAs($this->superAdmin());
        $this->post('/customers', $this->input(['branches' => []]))->assertSessionHasErrors('branches');
        $this->post('/customers', $this->input(['branches' => [$this->alpha->uid, $this->beta->uid]]))->assertSessionHasNoErrors();
        $party = Party::sole();
        $this->assertCount(2, $party->branches);
        $this->get("/customers/{$party->uid}/edit")->assertOk()->assertSee('value="'.$this->beta->uid.'" checked', false)->assertDontSee('more than one branch');

        $this->put("/customers/{$party->uid}", $this->input(['branches' => [$this->beta->uid]]))->assertSessionHasNoErrors();
        $this->assertSame([$this->beta->id], $party->fresh()->branches->modelKeys());

        $closed = Branch::factory()->create(['is_active' => false]);
        $this->put("/customers/{$party->uid}", $this->input(['branches' => [$closed->uid]]))->assertSessionHasErrors('branches.0');

        // A branch that became inactive stays, instead of being dropped on the next edit.
        $this->beta->update(['is_active' => false]);
        $this->put("/customers/{$party->uid}", $this->input(['branches' => [$this->alpha->uid, $this->beta->uid]]))->assertSessionHasNoErrors();
        $this->assertCount(2, $party->fresh()->branches);
    }

    public function test_the_list_shows_the_current_branch_or_all(): void
    {
        $here = Party::factory()->create(['company_name' => 'Here Ltd']);
        $here->branches()->attach($this->alpha);
        $there = Party::factory()->create(['company_name' => 'There Ltd', 'is_active' => false]);
        $there->branches()->attach($this->beta);
        Party::factory()->vendor()->create(['company_name' => 'Supplier Ltd'])->branches()->attach($this->alpha);

        $this->actingAs($this->superAdmin());
        $this->get('/customers')->assertSee('Here Ltd')->assertDontSee('There Ltd')->assertDontSee('Supplier Ltd');
        $this->get('/customers?branch=all')->assertSee('Here Ltd')->assertSee('There Ltd');
        $this->get('/customers?branch=all&status=active')->assertSee('Here Ltd')->assertDontSee('There Ltd');
        $this->get('/customers?branch=all&q=CUS-0002')->assertSee('There Ltd')->assertDontSee('Here Ltd');
        $this->get('/vendors')->assertSee('Supplier Ltd')->assertSee('VEN-0001')->assertDontSee('Here Ltd');
    }

    public function test_required_details_and_formats(): void
    {
        $this->actingAs($this->superAdmin());
        $post = fn (array $change) => $this->post('/customers', $this->input($change));

        $post(['company_name' => ''])->assertSessionHasErrors('company_name');
        $post(['kind' => 'individual', 'name' => ''])->assertSessionHasErrors('name');
        $post(['mobile' => ''])->assertSessionHasErrors('mobile');
        $post(['mobile' => '12345'])->assertSessionHasErrors('mobile');
        $post(['state' => ''])->assertSessionHasErrors('state');
        $post(['pincode' => '123'])->assertSessionHasErrors('pincode');
        $post(['pan' => 'ABC'])->assertSessionHasErrors('pan');
        $post(['tds_percent' => '90'])->assertSessionHasErrors('tds_percent');
        $post(['website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');
        $post(['gst_treatment' => 'regular', 'gstin' => ''])->assertSessionHasErrors('gstin');
        $post(['gst_treatment' => 'regular', 'gstin' => '27AAPFU0939F1ZA', 'state' => 'Maharashtra'])->assertSessionHasErrors('gstin');
        $post(['gst_treatment' => 'regular', 'gstin' => self::GSTIN])->assertSessionHasErrors('gstin'); // Tamil Nadu chosen
        $this->assertSame(0, Party::count());

        // An individual has no business name, and an unregistered one no GSTIN.
        $post(['kind' => 'individual', 'gstin' => self::GSTIN, 'mobile' => '', 'email' => 'A@B.test'])->assertSessionHasNoErrors();
        $party = Party::sole();
        $this->assertSame([null, null, 'a@b.test', 'Asha Raman'], [$party->company_name, $party->gstin, $party->email, $party->displayName()]);
    }

    public function test_personal_and_business_dates(): void
    {
        $this->actingAs($this->superAdmin());
        $dates = ['birth_date' => '1990-05-14', 'wedding_date' => '2015-02-08', 'opening_date' => '2018-06-01'];

        $this->post('/customers', $this->input(['birth_date' => today()->addDay()->format('Y-m-d')]))->assertSessionHasErrors('birth_date');
        $this->post('/customers', $this->input(['wedding_date' => '1980-01-01'] + $dates))->assertSessionHasErrors('wedding_date');
        $this->post('/customers', $this->input(['opening_date' => 'soon'] + $dates))->assertSessionHasErrors('opening_date');
        $this->post('/customers', $this->input(['birth_date' => '', 'wedding_date' => '', 'opening_date' => '']))->assertSessionHasNoErrors();

        $party = Party::sole();
        $this->put("/customers/{$party->uid}", $this->input($dates))->assertSessionHasNoErrors();
        $this->get("/customers/{$party->uid}")->assertSee('14 May 1990')->assertSee('08 Feb 2015')->assertSee('01 Jun 2018');
        $this->get("/customers/{$party->uid}/edit")->assertSee('value="1990-05-14"', false)->assertSee('value="2018-06-01"', false);

        // Only a business has an opening date.
        $this->put("/customers/{$party->uid}", $this->input(['kind' => 'individual'] + $dates))->assertSessionHasNoErrors();
        $this->assertNull($party->fresh()->opening_date);
    }

    public function test_the_page_has_tabs(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/customers', $this->input());
        $customer = Party::sole();
        $this->put("/customers/{$customer->uid}", $this->input(['city' => 'Salem', 'tds_percent' => '2']));
        $other = Party::factory()->create();
        $vendor = Party::factory()->vendor()->create();

        $this->get("/customers/{$customer->uid}")->assertOk()->assertSeeInOrder(['Proforma Invoice', 'Tax Invoice', 'Non Tax Invoice', 'Payment Receipt', 'Ledger'])->assertSee('Balance due')->assertSee('Contact');
        foreach (['proforma-invoices' => 'No proforma invoices yet', 'tax-invoices' => 'No tax invoices yet', 'non-tax-invoices' => 'No non tax invoices yet', 'payment-receipts' => 'No payment receipts yet'] as $tab => $text) {
            $this->get("/customers/{$customer->uid}/{$tab}")->assertOk()->assertSee($text);
        }
        $this->get("/customers/{$customer->uid}/ledger")->assertOk()->assertSee('No invoices or payments in these dates');
        $this->get("/customers/{$customer->uid}/activity")->assertOk()->assertSee('Customer added')->assertSee('Details changed')->assertSee('city, TDS rate')->assertSee($admin->name);
        $this->get("/customers/{$other->uid}/activity")->assertOk()->assertSee('No activity yet');
        $this->get("/customers/{$customer->uid}/other")->assertNotFound();

        foreach (['bills', 'payments', 'ledger'] as $gone) {
            $this->get("/vendors/{$vendor->uid}/{$gone}")->assertNotFound(); // vendors have no billing
        }
        $this->get("/vendors/{$vendor->uid}")->assertOk()->assertSee('Paid in total')->assertDontSee('You owe')->assertDontSee('Billed');
        $this->get("/vendors/{$vendor->uid}/expenses")->assertOk()->assertSee('No expenses yet');
        $this->get('/vendors?branch=all')->assertSee('aria-label="View '.$vendor->displayName().'"', false);
        $this->get('/customers?branch=all')->assertSee('aria-label="View '.$customer->displayName().'"', false);
        $this->get("/vendors/{$vendor->uid}/tax-invoices")->assertNotFound();
        $this->get("/customers/{$vendor->uid}/ledger")->assertNotFound();
        $this->actingAs($this->userWith('vendors.view'))->get("/customers/{$customer->uid}/ledger")->assertForbidden();
        $this->actingAs($this->userWith('customers.view'))->get("/customers/{$customer->uid}")->assertOk()->assertDontSee('Proforma Invoice');
        $this->get("/customers/{$customer->uid}/proforma-invoices")->assertForbidden();
    }

    public function test_the_same_gstin_is_added_only_once_per_menu(): void
    {
        $this->actingAs($this->superAdmin());
        $gst = ['gst_treatment' => 'regular', 'gstin' => self::GSTIN, 'state' => 'Maharashtra'];

        $this->post('/customers', $this->input($gst))->assertSessionHasNoErrors();
        $this->post('/customers', $this->input($gst))->assertSessionHasErrors(['gstin' => 'Asha Traders (CUS-0001) already has this GSTIN. Edit it and add the branch there.']);
        $this->post('/vendors', $this->input($gst))->assertSessionHasNoErrors(); // one business can be both

        $customer = Party::firstWhere('type', 'customer');
        $this->put("/customers/{$customer->uid}", $this->input($gst))->assertSessionHasNoErrors();
    }

    public function test_vendor_bank_details_are_encrypted_and_masked(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/vendors/create')->assertOk()->assertSee('Bank details')->assertDontSee('Credit limit');

        $this->post('/vendors', $this->input(['bank_account' => '1234567890']))->assertSessionHasErrors('bank_code');
        $this->post('/vendors', $this->input(['bank_account' => '1234567890', 'bank_code' => 'HDFC1001234']))->assertSessionHasErrors('bank_code');
        $this->post('/vendors', $this->input(['bank_account' => '1234 5678 90', 'bank_code' => 'hdfc0001234', 'upi_id' => 'asha@okhdfc', 'udyam_number' => 'udyam-tn-00-1234567', 'credit_limit' => '500']))->assertSessionHasNoErrors();

        $vendor = Party::sole();
        $this->assertSame(['VEN-0001', '1234567890', null], [$vendor->code(), $vendor->bank_account, $vendor->credit_limit]);
        $this->assertStringNotContainsString('1234567890', DB::table('parties')->value('bank_account'));
        $this->get("/vendors/{$vendor->uid}")->assertSee('•••• 7890')->assertDontSee('1234567890');
    }

    public function test_someone_outside_india(): void
    {
        $this->actingAs($this->superAdmin());
        $abroad = ['gst_treatment' => 'overseas', 'mobile' => '+1 (415) 555-0100', 'region' => 'California', 'country' => 'United States', 'pincode' => '94105'];

        $this->post('/customers', $this->input(['country' => ''] + $abroad))->assertSessionHasErrors('country');
        $this->post('/customers', $this->input(['country' => 'India'] + $abroad))->assertSessionHasErrors('country');
        $this->post('/customers', $this->input($abroad))->assertSessionHasNoErrors();

        $party = Party::sole();
        $this->assertSame(['+14155550100', 'California', 'United States', null], [$party->mobile, $party->state, $party->country, $party->gstin]);
        $this->get("/customers/{$party->uid}/edit")->assertOk()->assertSee('value="California"', false);
    }

    public function test_customers_and_vendors_do_not_mix_and_numbers_are_not_reused(): void
    {
        $this->actingAs($this->superAdmin());
        $vendor = Party::factory()->vendor()->create();
        foreach ([$this->get("/customers/{$vendor->uid}"), $this->get("/customers/{$vendor->uid}/edit"), $this->put("/customers/{$vendor->uid}", $this->input()), $this->delete("/customers/{$vendor->uid}")] as $response) {
            $response->assertNotFound();
        }

        $this->delete("/vendors/{$vendor->uid}")->assertSessionHas('success');
        $this->assertSoftDeleted($vendor);
        $this->post('/vendors', $this->input());
        $this->assertSame('VEN-0002', Party::sole()->code());
    }

    public function test_a_branch_with_customers_cannot_be_deleted(): void
    {
        $party = Party::factory()->create();
        $party->branches()->attach($this->alpha);
        $this->actingAs($this->superAdmin());

        $this->delete("/admin/branches/{$this->alpha->uid}")->assertSessionHas('warning');
        $this->assertModelExists($this->alpha);
    }

    public function test_needs_a_branch(): void
    {
        Branch::query()->delete();
        $this->actingAs($this->superAdmin());

        $this->get('/customers')->assertOk()->assertDontSee('New customer');
        $this->get('/customers/create')->assertRedirect('/customers');
    }
}
