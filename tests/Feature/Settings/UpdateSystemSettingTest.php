<?php

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\SystemSettingService;
use Database\Seeders\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);

    $this->actor = User::factory()->create([
        'is_active' => true,
    ]);

    $role = Role::query()
        ->where('slug', 'super_admin')
        ->firstOrFail();

    $this->actor->roles()->attach($role->getKey());

    $this->service = app(SystemSettingService::class);
});

test('super admin can create an allowed system setting', function () {
    $setting = $this->service->set(
        'app.company_name',
        'PT Trustindo Abadi Makmur',
        $this->actor
    );

    expect($setting->exists)->toBeTrue()
        ->and($setting->key)->toBe('app.company_name')
        ->and($setting->value)->toBe('PT Trustindo Abadi Makmur')
        ->and($setting->updated_by)->toBe($this->actor->getKey());

    $this->assertDatabaseHas('system_settings', [
        'key' => 'app.company_name',
        'value' => 'PT Trustindo Abadi Makmur',
    ]);

    $log = AuditLog::query()
        ->where('action', 'setting.created')
        ->firstOrFail();

    expect($log->actor_id)->toBe($this->actor->getKey())
        ->and($log->subject_type)->toBe($setting->getMorphClass())
        ->and($log->subject_id)->toBe($setting->getKey())
        ->and($log->new_values['value'])->toBe('PT Trustindo Abadi Makmur');
});

test('super admin can update a setting with audit history', function () {
    $this->service->set(
        'app.company_name',
        'Old Company',
        $this->actor
    );

    $setting = $this->service->set(
        'app.company_name',
        'New Company',
        $this->actor
    );

    expect($setting->value)->toBe('New Company');

    $log = AuditLog::query()
        ->where('action', 'setting.updated')
        ->firstOrFail();

    expect($log->actor_id)->toBe($this->actor->getKey())
        ->and($log->action)->toBe('setting.updated')
        ->and($log->subject_type)->toBe($setting->getMorphClass())
        ->and($log->subject_id)->toBe($setting->getKey())
        ->and($log->old_values['key'])->toBe('app.company_name')
        ->and($log->old_values['value'])->toBe('Old Company')
        ->and($log->new_values['key'])->toBe('app.company_name')
        ->and($log->new_values['value'])->toBe('New Company')
        ->and($log->created_at)->not->toBeNull();
});

test('unchanged settings do not generate duplicate audit logs', function () {
    $this->service->set(
        'app.company_name',
        'Trustindo',
        $this->actor
    );

    $this->service->set(
        'app.company_name',
        'Trustindo',
        $this->actor
    );

    expect(SystemSetting::query()->count())->toBe(1)
        ->and(AuditLog::query()->count())->toBe(1);
});

test('regular employees cannot update system settings', function () {
    $employee = User::factory()->create([
        'is_active' => true,
    ]);

    expect(fn () => $this->service->set(
        'app.company_name',
        'Unauthorized Company',
        $employee
    ))->toThrow(AuthorizationException::class);

    expect(SystemSetting::query()->count())->toBe(0);
});

test('unknown setting keys are rejected', function () {
    expect(fn () => $this->service->set(
        'app.secret_key',
        'secret-value',
        $this->actor
    ))->toThrow(InvalidArgumentException::class);

    expect(SystemSetting::query()->count())->toBe(0);
});

test('invalid setting values are rejected', function () {
    expect(fn () => $this->service->set(
        'app.company_name',
        '',
        $this->actor
    ))->toThrow(ValidationException::class);

    expect(SystemSetting::query()->count())->toBe(0);
});

test('setting creation is rolled back when audit logging fails', function () {
    $auditService = Mockery::mock(AuditLogService::class);

    $auditService->shouldReceive('recordSettingChange')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    app()->instance(AuditLogService::class, $auditService);

    expect(fn () => $this->service->set(
        'app.company_name',
        'Trustindo',
        $this->actor
    ))->toThrow(RuntimeException::class);

    expect(SystemSetting::query()->count())->toBe(0);
});

test('setting updates are rolled back when audit logging fails', function () {
    $existing = $this->service->set(
        'app.company_name',
        'Original Company',
        $this->actor
    );

    $auditService = Mockery::mock(AuditLogService::class);
    $auditService->shouldReceive('recordSettingChange')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    app()->instance(AuditLogService::class, $auditService);

    expect(fn () => $this->service->set(
        'app.company_name',
        'Changed Company',
        $this->actor
    ))->toThrow(RuntimeException::class);

    expect($existing->fresh()->value)->toBe('Original Company')
        ->and(SystemSetting::query()->count())->toBe(1)
        ->and(AuditLog::query()->count())->toBe(1);
});

test('inactive super admin cannot update system settings', function () {
    $this->actor->forceFill([
        'is_active' => false,
    ])->save();

    expect(fn () => $this->service->set(
        'app.company_name',
        'Unauthorized Company',
        $this->actor
    ))->toThrow(AuthorizationException::class);

    expect(SystemSetting::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('super admin without settings update permission cannot modify settings', function () {
    $role = Role::query()
        ->where('slug', 'super_admin')
        ->firstOrFail();

    $permission = Permission::query()
        ->where('slug', 'settings.update')
        ->firstOrFail();

    $role->permissions()->detach($permission->getKey());

    expect(fn () => $this->service->set(
        'app.company_name',
        'Unauthorized Company',
        $this->actor
    ))->toThrow(AuthorizationException::class);

    expect(SystemSetting::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('setting values are redacted in audit logs by default', function () {
    $definitions = config('system_settings.definitions');

    $definitions['app.company_name']['audit_values'] = false;

    config()->set('system_settings.definitions', $definitions);

    $setting = $this->service->set(
        'app.company_name',
        'Internal Company Name',
        $this->actor
    );

    $log = AuditLog::query()
        ->where('action', 'setting.created')
        ->firstOrFail();

    expect($setting->value)->toBe('Internal Company Name')
        ->and($log->new_values['value'])->toBe('[REDACTED]');
});
