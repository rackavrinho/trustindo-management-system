<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    $this->seed(RbacSeeder::class);

    $this->admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $role = Role::where('slug', 'super_admin')
        ->firstOrFail();

    $this->admin->roles()->attach($role->getKey());
});

test('guest cannot access system settings', function () {
    $this->get(route('settings.system.index'))
        ->assertRedirect(route('login'));

    $this->patch(route('settings.system.update'), [
        'key' => 'app.company_name',
        'value' => 'Trustindo',
    ])->assertRedirect(route('login'));
});

test('regular employee cannot view system settings', function () {
    $employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($employee)
        ->get(route('settings.system.index'))
        ->assertForbidden();
});

test('regular employee cannot update system settings', function () {
    $employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($employee)
        ->patch(route('settings.system.update'), [
            'key' => 'app.company_name',
            'value' => 'Unauthorized',
        ])
        ->assertForbidden();

    expect(SystemSetting::count())->toBe(0);
});

test('super admin can view system settings using inertia', function () {
    app(SystemSettingService::class)->set(
        'app.company_name',
        'PT Trustindo Abadi Makmur',
        $this->admin
    );

    $this->actingAs($this->admin)
        ->get(route('settings.system.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/system/index', false)
            ->has('settings', 1)
            ->where('settings.0.key', 'app.company_name')
            ->where('settings.0.value', 'PT Trustindo Abadi Makmur')
        );
});

test('super admin can update settings through HTTP endpoint', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.system.update'), [
            'key' => 'app.company_name',
            'value' => 'PT Trustindo Abadi Makmur',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $this->assertDatabaseHas('system_settings', [
        'key' => 'app.company_name',
        'value' => 'PT Trustindo Abadi Makmur',
        'updated_by' => $this->admin->getKey(),
    ]);

    $log = AuditLog::where('action', 'setting.created')
        ->firstOrFail();

    expect($log->actor_id)->toBe($this->admin->getKey())
        ->and($log->new_values['value'])
        ->toBe('PT Trustindo Abadi Makmur');
});

test('unknown setting key is rejected by HTTP validation', function () {
    $this->actingAs($this->admin)
        ->from(route('settings.system.index'))
        ->patch(route('settings.system.update'), [
            'key' => 'app.secret_key',
            'value' => 'secret',
        ])
        ->assertRedirect(route('settings.system.index'))
        ->assertSessionHasErrors('key');

    expect(SystemSetting::count())->toBe(0);
});

test('empty setting value is rejected', function () {
    $this->actingAs($this->admin)
        ->from(route('settings.system.index'))
        ->patch(route('settings.system.update'), [
            'key' => 'app.company_name',
            'value' => '',
        ])
        ->assertRedirect(route('settings.system.index'))
        ->assertSessionHasErrors('value');

    expect(SystemSetting::count())->toBe(0);
});
