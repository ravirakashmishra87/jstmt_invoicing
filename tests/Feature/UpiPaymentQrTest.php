<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\UpiPaymentQr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpiPaymentQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_payload_builds_upi_intent_with_amount_and_note(): void
    {
        $bank = BankAccount::create([
            'account_holder' => 'JST Machine Tools',
            'bank_name' => 'HDFC Bank',
            'account_number' => '1234567890',
            'ifsc' => 'HDFC0001234',
            'upi_id' => 'jst@okaxis',
            'upi_name' => 'JST Tools',
            'is_default' => true,
            'is_active' => true,
        ]);

        $payload = UpiPaymentQr::payload($bank, 1180.5, 'CI/2026-2027/001');

        $this->assertNotNull($payload);
        $this->assertStringStartsWith('upi://pay?', $payload);
        $this->assertStringContainsString('pa=jst%40okaxis', $payload);
        $this->assertStringContainsString('pn=JST%20Tools', $payload);
        $this->assertStringContainsString('am=1180.50', $payload);
        $this->assertStringContainsString('cu=INR', $payload);
        $this->assertStringContainsString('tn=CI%2F2026-2027%2F001', $payload);
    }

    public function test_payload_returns_null_without_upi_id(): void
    {
        $bank = BankAccount::create([
            'account_holder' => 'JST Machine Tools',
            'bank_name' => 'HDFC Bank',
            'account_number' => '1234567890',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->assertNull(UpiPaymentQr::payload($bank, 100, 'INV-1'));
        $this->assertNull(UpiPaymentQr::pngDataUri($bank, 100, 'INV-1'));
    }

    public function test_png_data_uri_is_generated_with_gd(): void
    {
        $bank = BankAccount::create([
            'account_holder' => 'JST Machine Tools',
            'bank_name' => 'HDFC Bank',
            'account_number' => '1234567890',
            'upi_id' => 'jst@oksbi',
            'is_default' => true,
            'is_active' => true,
        ]);

        $uri = UpiPaymentQr::pngDataUri($bank, 500, '2026-2027/001');

        $this->assertNotNull($uri);
        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $binary = base64_decode(substr($uri, strlen('data:image/png;base64,')), true);
        $this->assertNotFalse($binary);
        $this->assertGreaterThan(100, strlen($binary));
    }

    public function test_settings_can_save_bank_upi_details(): void
    {
        $user = $this->userWithPermissions(['settings.view', 'settings.edit']);
        $bank = BankAccount::create([
            'account_holder' => 'JST Machine Tools',
            'bank_name' => 'HDFC Bank',
            'branch' => 'Rajkot',
            'account_number' => '1234567890',
            'ifsc' => 'HDFC0001234',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->put(route('settings.banks.update', $bank), [
                'account_holder' => 'JST Machine Tools',
                'bank_name' => 'HDFC Bank',
                'branch' => 'Rajkot',
                'account_number' => '1234567890',
                'ifsc' => 'HDFC0001234',
                'upi_id' => 'JST@okaxis',
                'upi_name' => 'JST Machine Tools',
                'is_default' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('settings.index', ['tab' => 'banks']));

        $bank->refresh();
        $this->assertSame('jst@okaxis', $bank->upi_id);
        $this->assertSame('JST Machine Tools', $bank->upi_name);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function userWithPermissions(array $slugs): User
    {
        $role = Role::create([
            'name' => 'Settings',
            'slug' => 'settings-test-'.uniqid(),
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
            'name' => 'Settings User',
            'email' => 'settings-'.uniqid().'@example.com',
            'username' => 'settings_'.uniqid(),
            'password' => 'password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }
}
