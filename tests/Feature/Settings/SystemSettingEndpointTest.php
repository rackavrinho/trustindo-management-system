<?php

use App\Models\AuditLog;
use App\Models\Permission;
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

test('integrations page reports the current public file storage driver and symlink state', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.integrations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/integrations')
            ->where('fileStorage.publicDiskDriver', config('filesystems.disks.public.driver'))
            ->where('fileStorage.publicStorageLinked', is_link(public_path('storage')) && is_dir(public_path('storage'))));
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

test('forbidden response keeps HTTP 403 and uses an Indonesian browser title', function () {
    config(['app.debug' => false, 'app.locale' => 'id']);
    $employee = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);

    $this->actingAs($employee)
        ->get(route('settings.system.index'))
        ->assertForbidden()
        ->assertSee('<title>Akses Ditolak</title>', false);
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

test('staff with both settings permissions still cannot access super admin settings', function () {
    $role = Role::create([
        'name' => 'Settings Staff',
        'slug' => 'settings_staff',
    ]);
    $role->permissions()->attach(
        Permission::query()->whereIn('slug', ['settings.view', 'settings.update'])->pluck('id')
    );

    $staff = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $staff->roles()->attach($role->id);

    $this->actingAs($staff)
        ->get(route('settings.system.index'))
        ->assertForbidden();

    $this->patch(route('settings.system.update'), [
        'key' => 'app.company_name',
        'value' => 'Unauthorized',
    ])->assertForbidden();

    expect(SystemSetting::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'authorization.denied')->count())->toBe(2);
});

test('super admin without view permission cannot read system settings', function () {
    Role::query()->where('slug', 'super_admin')->firstOrFail()
        ->permissions()->detach(Permission::query()->where('slug', 'settings.view')->value('id'));

    $this->actingAs($this->admin)
        ->get(route('settings.system.index'))
        ->assertForbidden();
});

test('super admin without update permission sees read only settings and cannot post changes', function () {
    Role::query()->where('slug', 'super_admin')->firstOrFail()
        ->permissions()->detach(Permission::query()->where('slug', 'settings.update')->value('id'));

    $this->actingAs($this->admin)
        ->get(route('settings.system.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/system/index', false)
            ->where('canEdit', false)
        );

    $this->patch(route('settings.system.update'), [
        'key' => 'app.company_name',
        'value' => 'Unauthorized',
    ])->assertForbidden();

    expect(SystemSetting::query()->count())->toBe(0);
});

test('inactive and revoked sessions cannot access system settings', function () {
    $inactiveAdmin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $inactiveAdmin->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    $this->actingAs($inactiveAdmin);
    $inactiveAdmin->forceFill(['is_active' => false])->save();

    $this->get(route('settings.system.index'))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post(route('login'), [
        'email' => $this->admin->email,
        'password' => 'password',
    ])->assertRedirect();

    $this->admin->increment('session_version');

    $this->get(route('settings.system.index'))
        ->assertRedirect(route('login'));
    $this->assertGuest();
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
            ->where('canEdit', true)
        );
});

test('settings marked private are not exposed through inertia props', function () {
    $definitions = config('system_settings.definitions');
    $definitions['integration.private_token'] = [
        'type' => 'string',
        'group' => 'integration',
        'description' => 'Private integration token',
        'audit_values' => false,
        'expose_value' => false,
        'rules' => ['required', 'string', 'max:150'],
    ];
    config()->set('system_settings.definitions', $definitions);

    SystemSetting::query()->create([
        'key' => 'integration.private_token',
        'value' => 'test-secret-value',
        'type' => 'string',
        'group' => 'integration',
        'description' => 'Private integration token',
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.system.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.1.key', 'integration.private_token')
            ->where('settings.1.value', null)
            ->where('settings.1.is_masked', true)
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
        ->and($log->new_values['key'])->toBe('app.company_name')
        ->and($log->new_values['value'])
        ->toBe('PT Trustindo Abadi Makmur')
        ->and($log->created_at)->not->toBeNull();
});

test('unexpected metadata fields cannot be mass assigned through the HTTP endpoint', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.system.update'), [
            'key' => 'app.company_name',
            'value' => 'PT Trustindo Abadi Makmur',
            'id' => 900,
            'type' => 'boolean',
            'group' => 'security',
            'description' => 'Compromised metadata',
            'updated_by' => 900,
            'created_at' => '2000-01-01 00:00:00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $setting = SystemSetting::query()->sole();

    expect($setting->key)->toBe('app.company_name')
        ->and($setting->type)->toBe('string')
        ->and($setting->group)->toBe('general')
        ->and($setting->description)->toBe('Nama perusahaan yang ditampilkan pada aplikasi')
        ->and($setting->updated_by)->toBe($this->admin->id);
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

test('invalid HTTP update preserves the stored value and audit history', function () {
    app(SystemSettingService::class)->set(
        'app.company_name',
        'Existing Company',
        $this->admin
    );

    $this->actingAs($this->admin)
        ->from(route('settings.system.index'))
        ->patch(route('settings.system.update'), [
            'key' => 'app.company_name',
            'value' => str_repeat('x', 151),
        ])
        ->assertRedirect(route('settings.system.index'))
        ->assertSessionHasErrors('value');

    expect(SystemSetting::query()->where('key', 'app.company_name')->value('value'))
        ->toBe('Existing Company')
        ->and(AuditLog::query()->count())->toBe(1);
});
