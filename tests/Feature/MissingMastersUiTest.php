<?php

namespace Tests\Feature;

use App\Models\FinancialYear;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MissingMastersUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_masters_index_lists_new_master_types(): void
    {
        $user = $this->userWithPermissions(['masters.view']);

        $this->actingAs($user)
            ->get(route('masters.index'))
            ->assertOk()
            ->assertSee('States')
            ->assertSee('Warehouses')
            ->assertSee('Financial Years');
    }

    public function test_can_create_state_warehouse_and_financial_year(): void
    {
        $user = $this->userWithPermissions(['masters.view', 'masters.create']);

        $this->actingAs($user)
            ->post(route('masters.store', 'states'), [
                'name' => 'Test Territory',
                'code' => '99',
                'is_active' => '1',
            ])
            ->assertRedirect(route('masters.list', 'states'));

        $this->assertDatabaseHas('states', ['code' => '99', 'name' => 'Test Territory']);

        $this->actingAs($user)
            ->post(route('masters.store', 'warehouses'), [
                'name' => 'Spare Store',
                'code' => 'spare-'.uniqid(),
                'address' => 'Rajkot',
                'is_default' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('masters.list', 'warehouses'));

        $warehouse = Warehouse::query()->where('name', 'Spare Store')->firstOrFail();
        $this->assertTrue(str_starts_with($warehouse->code, 'SPARE-'));
        $this->assertTrue($warehouse->is_default);

        $this->actingAs($user)
            ->post(route('masters.store', 'financial-years'), [
                'name' => 'FY-TEST-99',
                'start_date' => '2099-04-01',
                'end_date' => '2100-03-31',
                'is_current' => '1',
            ])
            ->assertRedirect(route('masters.list', 'financial-years'));

        $fy = FinancialYear::query()->where('name', 'FY-TEST-99')->firstOrFail();
        $this->assertTrue((bool) $fy->is_current);
    }

    public function test_setting_current_financial_year_clears_previous_current(): void
    {
        $user = $this->userWithPermissions(['masters.view', 'masters.create', 'masters.edit']);

        $old = FinancialYear::create([
            'name' => 'FY-OLD-'.uniqid(),
            'start_date' => '2090-04-01',
            'end_date' => '2091-03-31',
            'is_current' => true,
        ]);

        $this->actingAs($user)
            ->post(route('masters.store', 'financial-years'), [
                'name' => 'FY-NEW-'.uniqid(),
                'start_date' => '2091-04-01',
                'end_date' => '2092-03-31',
                'is_current' => '1',
            ])
            ->assertRedirect();

        $this->assertFalse((bool) $old->fresh()->is_current);
        $this->assertSame(1, FinancialYear::query()->where('is_current', true)->count());
    }

    public function test_states_list_page_renders(): void
    {
        $user = $this->userWithPermissions(['masters.view']);
        State::query()->updateOrCreate(
            ['code' => '98'],
            ['name' => 'Demo State', 'is_active' => true]
        );

        $this->actingAs($user)
            ->get(route('masters.list', 'states'))
            ->assertOk()
            ->assertSee('Demo State')
            ->assertSee('98');
    }

    /**
     * @param  list<string>  $slugs
     */
    private function userWithPermissions(array $slugs): User
    {
        $role = Role::create([
            'name' => 'Masters',
            'slug' => 'masters-test-'.uniqid(),
            'description' => 'Test role',
        ]);

        foreach ($slugs as $slug) {
            [$module, $action] = explode('.', $slug, 2);
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'module' => $module,
                    'action' => $action,
                    'name' => ucfirst($module).' '.$action,
                ]
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return User::create([
            'name' => 'Masters User',
            'email' => 'masters-'.uniqid().'@example.com',
            'username' => 'masters_'.uniqid(),
            'password' => 'password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }
}
