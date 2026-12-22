<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\Party;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

/** Links and forms use a record's random code, never its id. */
class RandomCodeTest extends AdminTestCase
{
    /** @return array<string, array{0: string, 1: callable, 2: string}> address, record, method */
    public static function records(): array
    {
        return [
            'customer' => ['/customers/%s', fn () => Party::factory()->create(), 'get'],
            'customer tab' => ['/customers/%s/ledger', fn () => Party::factory()->create(), 'get'],
            'customer form' => ['/customers/%s/edit', fn () => Party::factory()->create(), 'get'],
            'customer delete' => ['/customers/%s', fn () => Party::factory()->create(), 'delete'],
            'vendor' => ['/vendors/%s', fn () => Party::factory()->vendor()->create(), 'get'],
            'branch' => ['/admin/branches/%s/edit', fn () => Branch::factory()->create(), 'get'],
            'branch delete' => ['/admin/branches/%s', fn () => Branch::factory()->create(), 'delete'],
            'year' => ['/admin/financial-years/%s', fn () => FinancialYear::factory()->for(Branch::orderBy('name')->first() ?? Branch::factory())->create(), 'get'],
            'role' => ['/admin/roles/%s/edit', fn () => Role::create(['name' => 'Bookkeeper', 'guard_name' => 'web']), 'get'],
            'permission delete' => ['/admin/permissions/%s', fn () => Permission::create(['name' => 'extra.thing', 'guard_name' => 'web']), 'delete'],
            'person' => ['/admin/access/%s/edit', fn () => User::factory()->create(), 'get'],
        ];
    }

    #[DataProvider('records')]
    public function test_a_record_opens_with_its_code_and_not_its_id(string $url, callable $make, string $method): void
    {
        $record = $make();
        $this->assertMatchesRegularExpression('/^[a-z0-9]{16}$/', $record->uid);
        $this->actingAs($this->superAdmin()->assignRole('Developer'));

        $this->{$method}(sprintf($url, $record->id))->assertNotFound();
        $this->assertNotNull($record->fresh());
        $this->assertContains($this->{$method}(sprintf($url, $record->uid))->status(), [200, 302]);
    }

    public function test_forms_do_not_accept_ids(): void
    {
        $branch = Branch::factory()->create();
        $role = Role::where('name', 'Client')->first();
        $this->actingAs($this->superAdmin());

        $this->post('/branch/switch', ['branch' => (string) $branch->id])->assertSessionHas('warning');
        $this->post('/customers', ['kind' => 'business', 'company_name' => 'X', 'mobile' => '9876543210', 'gst_treatment' => 'unregistered', 'state' => 'Kerala', 'payment_days' => 0, 'branches' => [(string) $branch->id]])
            ->assertSessionHasErrors('branches.0');
        $this->put('/admin/roles/permissions', ['roles' => [(string) $role->id], 'matrix' => [$role->id => ['branches.view']], 'complete' => 1]);
        $this->assertFalse($role->fresh()->hasPermissionTo('branches.view'));
    }

    public function test_pages_do_not_show_ids(): void
    {
        $branch = Branch::factory()->create();
        $branch->forceFill(['id' => 987654])->save();
        $party = Party::factory()->create();
        $party->forceFill(['id' => 876543])->save();
        $party->branches()->sync([987654]);
        $year = FinancialYear::factory()->create(['branch_id' => 987654]);
        $year->forceFill(['id' => 765432])->save();
        $this->actingAs(User::factory()->create(['id' => 654321])->assignRole(config('access.super_admin')));

        foreach (['/home', '/customers', "/customers/{$party->uid}", "/customers/{$party->uid}/edit", '/customers/create', '/admin/branches', "/admin/branches/{$branch->uid}/edit",
            '/admin/financial-years', '/admin/financial-years/create', "/admin/financial-years/{$year->uid}", '/admin/access', '/admin/access/create', '/admin/roles', '/admin/roles/permissions'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            foreach (['987654', '876543', '765432', '654321'] as $id) {
                $this->assertDoesNotMatchRegularExpression("/(?<!\\d){$id}(?!\\d)/", $html, "{$url} shows an id");
            }
        }
    }
}
