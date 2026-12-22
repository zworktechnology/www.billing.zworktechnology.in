<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\User;
use App\Support\GstCalendar;
use App\Support\Money;
use Carbon\Carbon;
use Database\Factories\FinancialYearFactory;

class FinancialYearTest extends AdminTestCase
{
    private const OTHER_CODES = ['proforma_code' => 'P1', 'tax_code' => 'ZT', 'non_tax_code' => 'N1', 'receipt_code' => 'R1'];

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-21 10:00'));
        $this->branch = Branch::factory()->create(['name' => 'Alpha Branch']);
    }

    private function years(): FinancialYearFactory
    {
        return FinancialYear::factory()->state(['branch_id' => $this->branch->id]);
    }

    private function input(array $change = []): array
    {
        return $change + [
            'branch' => $this->branch->uid, 'code' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31',
            'files_gst' => 1, 'gst_scheme' => 'regular', 'gst_filing' => 'monthly', 'previous_turnover' => '', 'e_invoicing' => 0, 'lut_arn' => '',
            'proforma_code' => 'PI', 'tax_code' => 'ZW', 'non_tax_code' => 'NT', 'receipt_code' => 'PR',
        ];
    }

    public function test_permissions_are_enforced(): void
    {
        $year = $this->years()->starting(2025)->create();
        $url = "/admin/financial-years/{$year->uid}";

        $this->get('/admin/financial-years')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/financial-years')->assertForbidden();

        $this->actingAs($this->userWith('financial-years.view'));
        $this->get('/admin/financial-years')->assertOk()->assertSee('2025-26')->assertDontSee('New year');
        $this->get($url)->assertOk()->assertDontSee('Close year');
        $this->get('/admin/financial-years/create')->assertForbidden();
        $this->post('/admin/financial-years', $this->input())->assertForbidden();
        $this->put($url, $this->input())->assertForbidden();
        $this->delete($url)->assertForbidden();
        $this->patch("{$url}/close")->assertForbidden();
        $this->patch("{$url}/reopen")->assertForbidden();
    }

    public function test_add_a_year(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/admin/financial-years/create')->assertOk()->assertSee('value="2026-04-01"', false)->assertSee('ZW-2627-1226-001');

        $this->post('/admin/financial-years', $this->input(['previous_turnover' => '₹45,00,000.50', 'lut_arn' => 'ad330326000001x']))
            ->assertSessionHasNoErrors()->assertRedirect();

        $year = FinancialYear::sole();
        $this->assertSame('4500000.50', $year->previous_turnover);
        $this->assertSame('AD330326000001X', $year->lut_arn);
        $this->assertSame('current', $year->status());
        $this->get("/admin/financial-years/{$year->uid}")->assertOk()->assertSee('₹45,00,000.50')->assertSee('GSTR-3B');
        $this->assertDatabaseHas('auth_logs', ['event' => 'financial_year.created']);

        // The next suggestion follows on.
        $this->get('/admin/financial-years/create')->assertSee('value="2027-04-01"', false)->assertSee('2027-28');
    }

    public function test_dates_must_make_one_gst_year_and_not_overlap(): void
    {
        $this->actingAs($this->superAdmin());
        $post = fn (array $change) => $this->post('/admin/financial-years', $this->input($change));

        $post(['ends_on' => '2027-04-30'])->assertSessionHasErrors('ends_on');
        $post(['ends_on' => '2028-03-31'])->assertSessionHasErrors('ends_on');
        $post(['ends_on' => '2026-03-31'])->assertSessionHasErrors('ends_on');
        $post(['starts_on' => 'nonsense'])->assertSessionHasErrors('starts_on');
        $post(['starts_on' => '2016-04-01', 'ends_on' => '2017-03-31'])->assertSessionHasErrors('starts_on');

        // A business that started mid-year has a short first year.
        $post(['starts_on' => '2026-08-15'])->assertSessionHasNoErrors();
        $post(['code' => 'OTHER'])->assertSessionHasErrors('starts_on');
        $post(['starts_on' => '2027-04-01', 'ends_on' => '2028-03-31'])->assertSessionHasErrors('code');
        $this->assertSame(1, FinancialYear::count());
    }

    public function test_gst_and_invoice_number_rules(): void
    {
        $this->actingAs($this->superAdmin());
        $post = fn (array $change) => $this->post('/admin/financial-years', $this->input($change));

        $post(['gst_filing' => 'quarterly', 'previous_turnover' => '50000000.01'])->assertSessionHasErrors('gst_filing');
        $post(['tax_code' => 'ZWK'])->assertSessionHasErrors('tax_code');
        $post(['receipt_code' => ''])->assertSessionHasErrors('receipt_code');
        $post(['proforma_code' => 'P-'])->assertSessionHasErrors('proforma_code');
        $post(['non_tax_code' => 'zw'])->assertSessionHasErrors('non_tax_code'); // the tax invoices' code
        $post(['lut_arn' => 'SHORT'])->assertSessionHasErrors('lut_arn');
        $post(['previous_turnover' => '-5'])->assertSessionHasErrors('previous_turnover');
        $this->assertSame(0, FinancialYear::count());

        // Settings that don't apply to composition are dropped.
        $post(['gst_scheme' => 'composition', 'e_invoicing' => 1, 'lut_arn' => 'AD330326000001X'])->assertSessionHasNoErrors();
        $year = FinancialYear::sole();
        $this->assertSame(['quarterly', false, null], [$year->gst_filing, $year->e_invoicing, $year->lut_arn]);
        $this->get("/admin/financial-years/{$year->uid}")->assertSee('CMP-08')->assertDontSee('GSTR-3B');
    }

    public function test_edit_and_delete(): void
    {
        $this->actingAs($this->superAdmin());
        $year = $this->years()->create();
        $url = "/admin/financial-years/{$year->uid}";

        $this->get("{$url}/edit")->assertOk()->assertSee('value="2027-03-31"', false);
        $this->put($url, $this->input(['gst_filing' => 'quarterly']))->assertSessionHasNoErrors();
        $this->assertSame('quarterly', $year->fresh()->gst_filing);
        $this->get($url)->assertSee('PMT-06 tax payment, April');

        $this->delete($url)->assertSessionHas('success');
        $this->assertModelMissing($year);
    }

    public function test_only_an_ended_year_can_be_closed_and_a_closed_one_cannot_change(): void
    {
        $this->actingAs($admin = $this->superAdmin());
        $current = $this->years()->create();
        $past = $this->years()->starting(2025)->create();
        $url = "/admin/financial-years/{$past->uid}";

        $this->patch("/admin/financial-years/{$current->uid}/close")->assertSessionHas('warning');
        $this->assertFalse($current->fresh()->isClosed());

        $this->get($url)->assertSee('Close year');
        $this->patch("{$url}/close")->assertSessionHas('success');
        $this->assertSame($admin->id, $past->fresh()->closed_by);

        $this->get("{$url}/edit")->assertRedirect($url);
        $this->put($url, $this->input(['code' => 'CHANGED']))->assertSessionHas('warning');
        $this->delete($url)->assertSessionHas('warning');
        $this->assertSame('2025-26', $past->fresh()->code);

        $this->get($url)->assertSee('Reopen year')->assertSee('Closed');
        $this->patch("{$url}/reopen")->assertSessionHas('success');
        $this->assertSame('ended', $past->fresh()->status());
    }

    public function test_a_bill_date_finds_its_year(): void
    {
        $past = $this->years()->starting(2025)->create();
        $now = $this->years()->create();

        $this->assertTrue(FinancialYear::forDate($this->branch, Carbon::parse('2026-03-31 23:59'))->is($past));
        $this->assertTrue(FinancialYear::forDate($this->branch, Carbon::parse('2026-04-01 00:00'))->is($now));
        $this->assertTrue(FinancialYear::forDate($this->branch, Carbon::parse('2027-03-31 18:00'))->is($now));
        $this->assertNull(FinancialYear::forDate($this->branch, Carbon::parse('2027-04-01')));
        $this->assertTrue(FinancialYear::current($this->branch)->is($now));
    }

    public function test_each_branch_has_its_own_years(): void
    {
        $this->actingAs($this->superAdmin());
        $mine = $this->years()->create();
        $zeta = Branch::factory()->create(['name' => 'Zeta Branch']);
        $theirs = FinancialYear::factory()->for($zeta)->create(self::OTHER_CODES + ['gst_filing' => 'quarterly']);

        $this->assertTrue(FinancialYear::current($this->branch)->is($mine));
        $this->assertTrue(FinancialYear::current($zeta)->is($theirs));

        // Working in Alpha: only Alpha's year can be seen or changed.
        $this->get('/admin/financial-years')->assertSee('Years of Alpha Branch')->assertSee('Tax Invoice: ZW-2627-1226-001')->assertDontSee('ZT-2627-1226-001');
        $url = "/admin/financial-years/{$theirs->uid}";
        foreach ([$this->get($url), $this->get("{$url}/edit"), $this->put($url, $this->input()), $this->patch("{$url}/close"), $this->patch("{$url}/reopen"), $this->delete($url)] as $response) {
            $response->assertRedirect('/admin/financial-years')->assertSessionHas('warning');
        }
        $this->assertSame('quarterly', $theirs->fresh()->gst_filing);

        // Switching from a year's page lands on the new branch's list.
        $this->from("/admin/financial-years/{$mine->uid}")->post('/branch/switch', ['branch' => $zeta->uid])
            ->assertRedirect('/admin/financial-years')->assertSessionHas('success');
    }

    public function test_the_chosen_branch_decides_which_years_open(): void
    {
        $zeta = Branch::factory()->create(['name' => 'Zeta Branch']);
        $year = FinancialYear::factory()->for($zeta)->create();
        $admin = $this->superAdmin();
        $admin->forceFill(['current_branch_id' => $zeta->id])->save();

        $this->actingAs($admin)->get("/admin/financial-years/{$year->uid}")->assertOk()->assertSee('Zeta Branch');
    }

    public function test_two_branches_cannot_share_a_code_in_the_same_year(): void
    {
        $other = Branch::factory()->create(['name' => 'Zeta Branch']);
        FinancialYear::factory()->for($other)->create();
        $this->actingAs($this->superAdmin());

        // The form suggests codes nobody has.
        $this->get('/admin/financial-years/create')->assertOk()->assertSeeInOrder(['PF-2627-1226-001', 'TI-2627-1226-001', 'NI-2627-1226-001', 'RC-2627-1226-001']);
        $this->post('/admin/financial-years', $this->input())->assertSessionHasErrors(['proforma_code', 'tax_code', 'non_tax_code', 'receipt_code']);
        // Not even for another type.
        $mine = ['proforma_code' => 'PF', 'tax_code' => 'ZA', 'non_tax_code' => 'NI', 'receipt_code' => 'RC'];
        $this->post('/admin/financial-years', $this->input(['receipt_code' => 'PI'] + $mine))->assertSessionHasErrors(['receipt_code' => 'Zeta Branch already uses PI this year. Choose another code.']);
        $this->post('/admin/financial-years', $this->input($mine))->assertSessionHasNoErrors();
        $this->assertSame('ZA', $this->branch->financialYears()->sole()->tax_code);

        // The next year goes on with the branch's own codes.
        $this->get('/admin/financial-years/create')->assertSee('ZA-2728-0427-001')->assertSee('RC-2728-0427-001');
    }

    public function test_without_gst_returns_there_are_no_tax_invoices(): void
    {
        $this->actingAs($this->superAdmin());

        // The hidden tax code isn't checked. The year still gets a free one, ready for when GST is switched on.
        $this->post('/admin/financial-years', $this->input(['files_gst' => 0, 'tax_code' => '???', 'non_tax_code' => 'ZW']))->assertSessionHasNoErrors();
        $year = FinancialYear::sole();
        $this->assertSame(['ZW', 'TI'], [$year->non_tax_code, $year->tax_code]);
        $this->get("/admin/financial-years/{$year->uid}")->assertSee('Non Tax Invoice')->assertSee('Payment Receipt')->assertDontSee('TI-2627-1226-001');

        // Taking the hidden code for something else moves the hidden one.
        $this->put("/admin/financial-years/{$year->uid}", $this->input(['files_gst' => 0, 'non_tax_code' => 'TI']))->assertSessionHasNoErrors();
        $this->assertSame(['TI', 'ZW'], [$year->refresh()->non_tax_code, $year->tax_code]);

        $this->put("/admin/financial-years/{$year->uid}", $this->input(['tax_code' => 'ZW', 'non_tax_code' => 'NT']))->assertSessionHasNoErrors();
        $this->get("/admin/financial-years/{$year->uid}")->assertSee('ZW-2627-1226-001');
    }

    public function test_free_codes_never_run_into_taken_ones(): void
    {
        $taken = [];
        for ($i = 0; $i < 60; $i++) {
            $taken[] = $code = FinancialYear::freeCode('proforma', $taken);
            $this->assertMatchesRegularExpression('/^[A-Z0-9]{2}$/', $code);
        }
        $this->assertCount(60, array_unique($taken));
    }

    public function test_a_form_opened_for_another_branch_is_not_saved(): void
    {
        $other = Branch::factory()->create(['name' => 'Zeta Branch']);

        $this->actingAs($this->superAdmin())->post('/admin/financial-years', $this->input(['branch' => $other->uid]))->assertSessionHas('warning');
        $this->assertSame(0, FinancialYear::count());
    }

    public function test_needs_a_branch_and_a_branch_with_years_cannot_be_deleted(): void
    {
        $this->actingAs($this->superAdmin());
        $year = $this->years()->create();

        $this->delete("/admin/branches/{$this->branch->uid}")->assertSessionHas('warning');
        $this->assertModelExists($this->branch);

        $year->delete();
        $this->delete("/admin/branches/{$this->branch->uid}")->assertSessionHas('success');
        $this->get('/admin/financial-years')->assertOk()->assertSee('No active branch')->assertDontSee('New year');
        $this->get('/admin/financial-years/create')->assertRedirect('/admin/financial-years');
    }

    public function test_document_number_format(): void
    {
        $year = $this->years()->make();

        $this->assertSame(['proforma', 'tax', 'non_tax', 'receipt'], array_keys($year->documents()));
        $this->assertSame(['PI-2627-1226-001', 'ZW-2627-1226-001', 'NT-2627-1226-001', 'PR-2627-1226-001'], array_map($year->sampleNumber(...), array_keys($year->documents())));
        $this->assertSame('ZW-2627-0127-999', $year->documentNumber('tax', 999, Carbon::parse('2027-01-05')));
        $this->assertSame(16, strlen($year->documentNumber('receipt', 999, today())));
        $this->assertSame('ZW-2728-0427-001', $this->years()->starting(2027)->make()->sampleNumber('tax'));
    }

    public function test_gst_calendar(): void
    {
        $dates = fn (array $period) => array_map(fn ($r) => $r['name'].' '.$r['due']->format('Y-m-d'), $period['returns']);

        $monthly = GstCalendar::periods($this->years()->make());
        $this->assertCount(12, $monthly);
        $this->assertSame('042026', $monthly[0]['period']);
        $this->assertSame(['GSTR-1 2026-05-11', 'GSTR-3B 2026-05-20'], $dates($monthly[0]));
        $this->assertSame(['GSTR-1 2027-04-11', 'GSTR-3B 2027-04-20'], $dates($monthly[11]));

        $quarterly = GstCalendar::periods($this->years()->make(['gst_filing' => 'quarterly']));
        $this->assertSame(['062026', '092026', '122026', '032027'], array_column($quarterly, 'period'));
        $this->assertSame([
            'PMT-06 tax payment, April 2026-05-25', 'PMT-06 tax payment, May 2026-06-25', 'GSTR-1 2026-07-13', 'GSTR-3B 2026-07-22',
        ], $dates($quarterly[0]));

        $late = GstCalendar::periods($this->years()->make(['starts_on' => '2026-08-15', 'gst_scheme' => 'composition']));
        $this->assertSame(['Aug – Sep 2026', 'Oct – Dec 2026', 'Jan – Mar 2027'], array_column($late, 'label'));
        $this->assertSame(['CMP-08 2026-10-18'], $dates($late[0]));
        $this->assertSame('2027-12-31', GstCalendar::annual($this->years()->make())['due']->format('Y-m-d'));
    }

    public function test_a_branch_that_does_not_file_gst_gets_years_without_returns(): void
    {
        $this->branch->update(['files_gst' => false]);
        $this->actingAs($this->superAdmin());
        $this->get('/admin/financial-years/create')->assertOk()->assertDontSee('name="files_gst" value="1" role="switch" checked', false);

        // GST fields are hidden, so what they contain must not stop the save.
        $this->post('/admin/financial-years', $this->input(['files_gst' => 0, 'gst_filing' => 'quarterly', 'previous_turnover' => '90000000', 'lut_arn' => 'BAD']))
            ->assertSessionHasNoErrors();

        $year = FinancialYear::sole();
        $this->assertFalse($year->files_gst);
        $this->assertNull($year->lut_arn);
        $this->assertSame([[], null], [GstCalendar::periods($year), GstCalendar::annual($year)]);
        $this->get("/admin/financial-years/{$year->uid}")->assertOk()->assertSee('Not filed')->assertSee('NT-2627-1226-001')
            ->assertDontSee('GST return dates')->assertDontSee('GSTR')->assertDontSee('LUT number');
        $this->get('/admin/financial-years')->assertSee('No GST returns');
    }

    public function test_switching_gst_on_a_branch_changes_only_years_that_have_not_ended(): void
    {
        $this->actingAs($this->superAdmin());
        $past = $this->years()->starting(2025)->create();
        $now = $this->years()->create(['gst_filing' => 'quarterly']);
        $next = $this->years()->starting(2027)->create();
        $other = FinancialYear::factory()->create(self::OTHER_CODES);
        $save = fn (int $files) => $this->put("/admin/branches/{$this->branch->uid}", ['name' => 'Alpha Branch', 'code' => 'ALPHA', 'is_active' => 1, 'files_gst' => $files])->assertSessionHasNoErrors();
        $state = fn () => array_map(fn ($y) => $y->fresh()->files_gst, [$past, $now, $next, $other]);

        $save(0)->assertSessionHas('success', 'Branch Alpha Branch updated. Its financial years no longer have GST returns.');
        $this->assertSame([true, false, false, true], $state());
        $this->get('/admin/branches')->assertSee("Doesn't file GST");

        // Back on: the year still has its own settings.
        $save(1);
        $this->assertSame([true, true, true, true], $state());
        $this->assertSame('quarterly', $now->fresh()->gst_filing);
    }

    public function test_one_year_can_differ_from_its_branch(): void
    {
        $this->actingAs($this->superAdmin());
        $year = $this->years()->starting(2025)->create();

        $this->put("/admin/financial-years/{$year->uid}", $this->input(['code' => '2025-26', 'starts_on' => '2025-04-01', 'ends_on' => '2026-03-31', 'files_gst' => 0]))->assertSessionHasNoErrors();
        $this->assertFalse($year->fresh()->files_gst);
        $this->assertTrue($this->branch->fresh()->files_gst);
    }

    public function test_indian_money_format(): void
    {
        $this->assertSame('₹0.00', Money::inr(0));
        $this->assertSame('₹999.00', Money::inr(999));
        $this->assertSame('₹1,000.00', Money::inr('1000'));
        $this->assertSame('₹1,23,45,678.50', Money::inr('12345678.5'));
        $this->assertSame('-₹1,00,000.00', Money::inr(-100000));
    }
}
