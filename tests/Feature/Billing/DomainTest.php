<?php

namespace Tests\Feature\Billing;

use App\Models\Branch;
use App\Models\Domain;
use App\Models\FinancialYear;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\TaxInvoice;
use Tests\Feature\Admin\AdminTestCase;

class DomainTest extends AdminTestCase
{
    private Branch $branch;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 10:00');
        $this->branch = Branch::factory()->create(['name' => 'Alpha Branch', 'code' => 'ALP', 'gstin' => '33DOKPR5517E1ZV', 'state' => 'Tamil Nadu']);
        FinancialYear::factory()->for($this->branch)->create();
        $this->customer = Party::factory()->create(['company_name' => 'Asha Traders']);
        $this->customer->branches()->sync([$this->branch->id]);
        $this->actingAs($this->superAdmin());
    }

    private function input(array $change = []): array
    {
        return $change + ['branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'name' => 'asha.com', 'is_active' => 1];
    }

    private function add(array $change): Domain
    {
        $this->post('/domains', $this->input($change))->assertSessionHasNoErrors()->assertRedirect();

        return Domain::latest('id')->first();
    }

    /** What the bill form sends. */
    private function bill(Domain $domain, array $renew, string $module = 'non-tax-invoices', array $change = [])
    {
        return $this->post("/{$module}", $change + [
            'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => today()->format('Y-m-d'), 'domain' => $domain->uid, 'renew' => $renew,
            'items' => [['description' => 'Renewal', 'hsn' => '998313', 'quantity' => '1', 'unit' => 'Y', 'rate' => '1000', 'tax_rate' => '18']],
        ]);
    }

    private function next(Domain $domain, string $service): ?string
    {
        return $domain->fresh()->nextDue($service)?->format('Y-m-d');
    }

    public function test_reminders_start_30_days_before_and_stop_when_billed(): void
    {
        $domain = $this->add(['name' => 'https://www.Asha.com/', 'domain_day' => 23, 'domain_month' => 1, 'server_day' => 24, 'server_month' => 1]);
        $this->assertSame(['asha.com', '2027-01-23', '2027-01-24'], [$domain->name, $this->next($domain, 'domain'), $this->next($domain, 'server')]);

        // The domain is 30 days away, the server 31.
        $this->assertSame(['domain'], array_keys($domain->fresh()->toBill()));
        $this->get('/home')->assertOk()->assertSee('Domain renewal, make the bill')->assertDontSee('Server renewal')->assertSee('app-nav__count', false);
        $this->get('/domains')->assertOk()->assertSeeInOrder(['asha.com', 'Asha Traders', '23 Jan 2027', 'In 30 days', '24 Jan 2027'])->assertDontSee('charge');

        $this->travelTo('2026-12-28');
        $this->assertSame(['domain', 'server'], array_keys($domain->fresh()->toBill()));
        $this->get("/domains/{$domain->uid}")->assertOk()->assertSee('Already billed')->assertSee('Tax invoice');
        $to = $this->get("/domains/{$domain->uid}/bill?type=tax-invoices&services[]=domain&services[]=server")->assertRedirect()->headers->get('Location');
        $this->get($to)->assertOk()->assertSee('Domain renewal - asha.com (23 Jan 2027 to 22 Jan 2028)')->assertSee('Server renewal - asha.com (24 Jan 2027 to 23 Jan 2028)')
            ->assertSee('name="renew[server]" value="2027-01-24"', false);

        $this->bill($domain, ['domain' => '2027-01-23', 'server' => '2027-01-24'], 'tax-invoices')->assertSessionHasNoErrors();
        $invoice = TaxInvoice::sole();
        $this->assertSame(['2028-01-23', '2028-01-24', []], [$this->next($domain, 'domain'), $this->next($domain, 'server'), $domain->fresh()->toBill()]);
        $this->get('/home')->assertDontSee('make the bill')->assertDontSee('app-nav__count', false);
        $this->get("/domains/{$domain->uid}")->assertOk()->assertSee($invoice->number);

        // A cancelled or deleted bill has to be made again.
        $this->patch("/tax-invoices/{$invoice->uid}/cancel");
        $this->assertSame('2027-01-23', $this->next($domain, 'domain'));
        $this->patch("/tax-invoices/{$invoice->uid}/restore");
        $this->assertSame('2028-01-23', $this->next($domain, 'domain'));
        $this->delete("/tax-invoices/{$invoice->uid}");
        $this->assertSame('2027-01-23', $this->next($domain, 'domain'));
        $this->get("/domains/{$domain->uid}")->assertOk()->assertSee('Deleted');

        // Next year it asks again.
        $this->bill($domain, ['domain' => '2027-01-23'])->assertSessionHasNoErrors();
        $this->travelTo('2027-12-30');
        $this->assertSame(['server', 'domain'], array_keys($domain->fresh()->toBill()));
        $this->assertSame(['2028-01-23', '2027-01-24'], [$this->next($domain, 'domain'), $this->next($domain, 'server')]);
        $this->get('/home')->assertSee('Server renewal passed, not billed');
    }

    public function test_a_server_only_customer(): void
    {
        $domain = $this->add(['server_day' => 1, 'server_month' => 1]);
        $this->assertSame([['server'], null], [$domain->services(), $domain->nextDue('domain')]);
        $this->get('/domains?show=due')->assertOk()->assertSee('Not with us')->assertSee('In 8 days');
        $this->get("/non-tax-invoices/create?domain={$domain->uid}")->assertOk()->assertSee('Server renewal - asha.com')->assertDontSee('Domain renewal - ');

        // A proforma counts too, also after it became an invoice.
        $this->bill($domain, ['server' => '2027-01-01'], 'proformas', ['with_tax' => 0])->assertSessionHasNoErrors();
        $this->assertSame([], $domain->fresh()->toBill());
        $proforma = Proforma::sole();
        $this->post('/non-tax-invoices', ['from' => $proforma->uid, 'branch' => $this->branch->uid, 'customer' => $this->customer->uid, 'invoice_date' => '2026-12-24',
            'items' => [['description' => 'Renewal', 'quantity' => '1', 'unit' => 'Y', 'rate' => '1000']]])->assertSessionHasNoErrors();
        $this->assertSame([], $domain->fresh()->toBill());
    }

    public function test_the_same_renewal_is_not_billed_twice(): void
    {
        $domain = $this->add(['domain_day' => 5, 'domain_month' => 1]);
        $this->bill($domain, ['domain' => '2027-01-05'])->assertSessionHasNoErrors();
        $this->bill($domain, ['domain' => '2027-01-05'])->assertSessionHasErrors('renew');
        $this->assertSame(1, NonTaxInvoice::count());

        $other = Party::factory()->create(['company_name' => 'Bala Stores']);
        $other->branches()->sync([$this->branch->id]);
        $this->bill($domain, ['domain' => '2028-01-05'], change: ['customer' => $other->uid])->assertSessionHasErrors('customer');
        $this->customer->update(['is_active' => false]);
        $this->get("/non-tax-invoices/create?domain={$domain->uid}")->assertRedirect("/domains/{$domain->uid}")->assertSessionHas('warning');
    }

    public function test_marking_by_hand_and_correcting_dates(): void
    {
        $domain = $this->add(['domain_day' => 5, 'domain_month' => 1, 'server_day' => 29, 'server_month' => 2]);
        $this->assertSame('2027-02-28', $this->next($domain, 'server'));
        $this->post("/domains/{$domain->uid}/billed", ['service' => 'domain', 'due' => '2027-01-05'])->assertSessionHas('success');
        $this->post("/domains/{$domain->uid}/billed", ['service' => 'domain', 'due' => '2027-01-05'])->assertSessionHas('warning');
        $this->assertSame('2028-01-05', $this->next($domain, 'domain'));

        // A small correction is still the renewal that was billed.
        $this->put("/domains/{$domain->uid}", $this->input(['domain_day' => 12, 'domain_month' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(['2028-01-12', null], [$this->next($domain, 'domain'), $this->next($domain, 'server')]);
        $this->delete("/domains/{$domain->uid}/billed/{$domain->bills()->sole()->uid}")->assertSessionHas('success');
        $this->assertSame('2027-01-12', $this->next($domain, 'domain'));

        // Moved to a month far back: it asks for the next one, not for one long ago.
        $this->put("/domains/{$domain->uid}", $this->input(['domain_day' => 10, 'domain_month' => 3]));
        $this->assertSame('2027-03-10', $this->next($domain, 'domain'));

        // Stopped, no reminders; started again years later, only from then on.
        $this->put("/domains/{$domain->uid}", $this->input(['domain_day' => 10, 'domain_month' => 3, 'is_active' => 0]));
        $this->travelTo('2029-06-01');
        $this->assertSame([], $domain->fresh()->toBill());
        $this->get('/domains?show=stopped')->assertSee('asha.com');
        $this->put("/domains/{$domain->uid}", $this->input(['domain_day' => 10, 'domain_month' => 3, 'is_active' => 1]));
        $this->assertSame('2030-03-10', $this->next($domain, 'domain'));
    }

    public function test_the_form_is_checked(): void
    {
        $this->get('/domains')->assertOk()->assertSee('No domains yet');
        $this->get('/domains/create')->assertOk()->assertSee('Server renewal');
        $this->post('/domains', $this->input())->assertSessionHasErrors('services');
        $this->post('/domains', $this->input(['domain_day' => 31, 'domain_month' => 4]))->assertSessionHasErrors('domain_day');
        $this->post('/domains', $this->input(['domain_day' => 3]))->assertSessionHasErrors('domain_month');
        $this->post('/domains', $this->input(['customer' => 'x', 'server_day' => 3, 'server_month' => 3]))->assertSessionHasErrors('customer');
        $domain = $this->add(['server_day' => 3, 'server_month' => 3]);
        $this->post('/domains', $this->input(['name' => 'ASHA.com', 'server_day' => 3, 'server_month' => 3]))->assertSessionHasErrors('name');
        $this->get("/domains/{$domain->uid}/edit")->assertOk()->assertSee('Remind me');
        $this->get('/domains?q[]=1&show[]=2')->assertOk();
        $this->get("/domains/{$domain->uid}/bill?type=home&services[]=server")->assertRedirect("/domains/{$domain->uid}");

        $this->delete("/customers/{$this->customer->uid}")->assertSessionHas('warning');
        $this->delete("/domains/{$domain->uid}")->assertRedirect('/domains');
        $this->assertSame(0, Domain::count());
    }

    public function test_it_needs_its_own_permission(): void
    {
        $domain = $this->add(['server_day' => 3, 'server_month' => 1]);
        $this->actingAs($this->userWith('non-tax-invoices.view', 'non-tax-invoices.create'));
        $this->get('/domains')->assertForbidden();
        $this->get('/home')->assertOk()->assertDontSee('asha.com')->assertDontSee('/domains');
        $this->get("/non-tax-invoices/create?domain={$domain->uid}")->assertForbidden();

        $this->actingAs($this->userWith('domains.view'));
        $this->get('/home')->assertOk()->assertSee('asha.com');
        $this->get("/domains/{$domain->uid}")->assertOk()->assertDontSee('Already billed')->assertDontSee('Make bill');
        $this->post("/domains/{$domain->uid}/billed", ['service' => 'server', 'due' => '2027-01-03'])->assertForbidden();
        $this->delete("/domains/{$domain->uid}")->assertForbidden();
    }
}
