<?php

use App\Models\AuditLog;
use App\Models\Role;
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
        'name' => 'Admin Trustindo',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $role = Role::query()
        ->where('slug', 'super_admin')
        ->firstOrFail();

    $this->admin->roles()->attach($role->getKey());

    $this->service = app(SystemSettingService::class);
});

test('setting creation appears in audit log history', function () {
    $this->service->set(
        'app.company_name',
        'PT Trustindo Abadi Makmur',
        $this->admin
    );

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/index', false)
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'setting.created')
            ->where('logs.data.0.actor.name', 'Admin Trustindo')
            ->where('logs.data.0.new_values.key', 'app.company_name')
            ->where('logs.data.0.new_values.value', 'PT Trustindo Abadi Makmur')
            ->etc()
        );
});

test('setting updates can be filtered by action', function () {
    $this->service->set(
        'app.company_name',
        'Old Company',
        $this->admin
    );

    $this->service->set(
        'app.company_name',
        'New Company',
        $this->admin
    );

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index', [
            'action' => 'setting.updated',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/index', false)
            ->where('logs.total', 1)
            ->where('logs.data.0.action', 'setting.updated')
            ->where('logs.data.0.old_values.value', 'Old Company')
            ->where('logs.data.0.new_values.value', 'New Company')
            ->where('filters.action', 'setting.updated')
            ->etc()
        );
});

test('setting audit details show allowed old and new values', function () {
    $this->service->set(
        'app.company_name',
        'Old Company',
        $this->admin
    );

    $setting = $this->service->set(
        'app.company_name',
        'New Company',
        $this->admin
    );

    $log = AuditLog::query()
        ->where('action', 'setting.updated')
        ->firstOrFail();

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/show', false)
            ->where('log.action', 'setting.updated')
            ->where('log.subject.id', $setting->getKey())
            ->where('log.old_values.key', 'app.company_name')
            ->where('log.old_values.value', 'Old Company')
            ->where('log.new_values.value', 'New Company')
            ->etc()
        );
});

test('setting values remain redacted when audit exposure is disabled', function () {
    $this->service->set(
        'app.company_name',
        'Sensitive Company Value',
        $this->admin
    );

    $log = AuditLog::query()
        ->where('action', 'setting.created')
        ->firstOrFail();

    expect($log->new_values['value'])
        ->toBe('Sensitive Company Value');

    $definitions = config('system_settings.definitions');

    $definitions['app.company_name']['audit_values'] = false;

    config()->set('system_settings.definitions', $definitions);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/index', false)
            ->where('logs.data.0.new_values.key', 'app.company_name')
            ->where('logs.data.0.new_values.value', '[REDACTED]')
            ->etc()
        );

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/show', false)
            ->where('log.new_values.key', 'app.company_name')
            ->where('log.new_values.value', '[REDACTED]')
            ->etc()
        );
});
