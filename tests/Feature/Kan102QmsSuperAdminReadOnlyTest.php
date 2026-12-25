<?php

use App\Models\Department;
use App\Models\InternalAudit;
use App\Models\Permission;
use App\Models\Position;
use App\Models\ProblemRecord;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    app(RbacSeeder::class)->run();
});

it('keeps Super Admin QMS read access across departments after revoking only its eight legacy mutation grants', function (): void {
    $suffix = Str::upper(Str::random(7));
    $homeDepartment = Department::query()->firstOrCreate(['code' => 'QMS'], ['name' => 'QMS', 'is_active' => true]);
    $recordDepartment = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $position = Position::query()->create(['department_id' => $homeDepartment->id, 'code' => 'POS'.$suffix, 'name' => 'Oversight '.$suffix, 'is_active' => true]);
    $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $superAdmin = User::factory()->create([
        'position_id' => $position->id,
        'is_active' => true,
        'email_verified_at' => now(),
        'module_access_configured' => true,
    ]);
    $superAdmin->roles()->attach($superAdminRole);
    $superAdmin->departmentAccessScopes()->attach($homeDepartment->id);
    $superAdmin->configureModuleAccess(['qms']);

    $legacySlugs = [
        'internal_audits.create', 'internal_audits.update', 'internal_audits.change_status', 'internal_audits.cross_department',
        'problem_records.create', 'problem_records.update', 'problem_records.change_status', 'problem_records.cross_department',
    ];
    $superAdminRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $legacySlugs)->pluck('id'));

    $audit = InternalAudit::query()->create([
        'submission_token' => (string) Str::uuid(),
        'audit_number' => 'IA-'.$suffix,
        'title' => 'Cross-department oversight record',
        'audit_type' => 'Internal review',
        'department_id' => $recordDepartment->id,
        'scheduled_date' => '2026-12-12',
        'created_by' => $superAdmin->id,
    ]);
    $problem = ProblemRecord::query()->create([
        'submission_token' => (string) Str::uuid(),
        'problem_number' => 'PR-'.$suffix,
        'title' => 'Cross-department oversight problem',
        'problem_type' => 'Process',
        'description' => 'Review only',
        'department_id' => $recordDepartment->id,
        'reported_date' => '2026-12-12',
        'created_by' => $superAdmin->id,
    ]);
    $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
    $userRole = Role::query()->where('slug', 'user')->firstOrFail();
    $adminSlugsBefore = $adminRole->permissions()->orderBy('slug')->pluck('slug')->all();
    $userSlugsBefore = $userRole->permissions()->orderBy('slug')->pluck('slug')->all();

    $this->artisan('rbac:kan102-grants --apply')
        ->expectsConfirmation('Apply 0 addition(s) and 8 revocation(s) to database '.DB::selectOne('select current_database() as name')->name.'?', 'yes')
        ->expectsOutputToContain('Applied 0 addition(s) and 8 revocation(s); unrelated grants were preserved.')
        ->assertSuccessful();

    $superAdmin = $superAdmin->fresh();
    expect($superAdmin->hasPermission('qms.access'))->toBeTrue()
        ->and($superAdmin->hasPermission('internal_audits.view'))->toBeTrue()
        ->and($superAdmin->hasPermission('problem_records.view'))->toBeTrue()
        ->and($superAdmin->hasPermission('internal_audits.cross_department'))->toBeFalse()
        ->and($superAdmin->hasPermission('problem_records.cross_department'))->toBeFalse()
        ->and($superAdminRole->fresh()->permissions()->whereIn('slug', $legacySlugs)->exists())->toBeFalse()
        ->and($adminRole->fresh()->permissions()->orderBy('slug')->pluck('slug')->all())->toBe($adminSlugsBefore)
        ->and($userRole->fresh()->permissions()->orderBy('slug')->pluck('slug')->all())->toBe($userSlugsBefore);

    $makeScopedActor = function (Role $role, string $label) use ($homeDepartment): User {
        $suffix = Str::upper(Str::random(7));
        $position = Position::query()->create([
            'department_id' => $homeDepartment->id,
            'code' => $label.$suffix,
            'name' => $label.' QMS',
            'is_active' => true,
        ]);
        $actor = User::factory()->create([
            'position_id' => $position->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'module_access_configured' => true,
        ]);
        $actor->roles()->attach($role);
        $actor->departmentAccessScopes()->attach($homeDepartment->id);
        $actor->configureModuleAccess(['qms']);

        return $actor;
    };
    $admin = $makeScopedActor($adminRole->fresh(), 'ADMIN');
    $user = $makeScopedActor($userRole->fresh(), 'USER');
    $homeAudit = InternalAudit::query()->create([
        'submission_token' => (string) Str::uuid(),
        'audit_number' => 'IA-HOME-'.$suffix,
        'title' => 'Scoped operational audit',
        'audit_type' => 'Internal review',
        'department_id' => $homeDepartment->id,
        'scheduled_date' => '2026-12-12',
        'created_by' => $superAdmin->id,
    ]);
    $homeProblem = ProblemRecord::query()->create([
        'submission_token' => (string) Str::uuid(),
        'problem_number' => 'PR-HOME-'.$suffix,
        'title' => 'Scoped operational problem',
        'problem_type' => 'Process',
        'description' => 'Operational scope check',
        'department_id' => $homeDepartment->id,
        'reported_date' => '2026-12-12',
        'created_by' => $superAdmin->id,
    ]);
    expect($admin->can('create', InternalAudit::class))->toBeTrue()
        ->and($admin->can('update', $homeAudit))->toBeTrue()
        ->and($admin->can('create', ProblemRecord::class))->toBeTrue()
        ->and($admin->can('changeStatus', $homeProblem))->toBeTrue()
        ->and($user->can('create', InternalAudit::class))->toBeTrue()
        ->and($user->can('update', $homeAudit))->toBeTrue()
        ->and($user->can('create', ProblemRecord::class))->toBeTrue()
        ->and($user->can('changeStatus', $homeProblem))->toBeFalse();

    $this->actingAs($superAdmin)->get(route('qms.internal-audits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('records.total', 2)
            ->where('records.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $audit->id && $row['canUpdate'] === false)));
    $this->get(route('qms.internal-audits.show', $audit))->assertOk();
    $this->get(route('qms.problem-records.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('records.total', 2)
            ->where('records.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $problem->id && $row['canUpdate'] === false)));
    $this->get(route('qms.problem-records.show', $problem))->assertOk();
    $this->actingAs($admin)->get(route('qms.internal-audits.show', $audit))->assertForbidden();
    $this->actingAs($user)->get(route('qms.problem-records.show', $problem))->assertForbidden();

    $this->actingAs($superAdmin);
    $this->get(route('qms.internal-audits.create'))->assertForbidden();
    $this->post(route('qms.internal-audits.store'), [])->assertForbidden();
    $this->get(route('qms.internal-audits.edit', $audit))->assertForbidden();
    $this->put(route('qms.internal-audits.update', $audit), [])->assertForbidden();
    $this->patch(route('qms.internal-audits.change-status', $audit), ['status' => 'completed'])->assertForbidden();
    $this->get(route('qms.problem-records.create'))->assertForbidden();
    $this->post(route('qms.problem-records.store'), [])->assertForbidden();
    $this->get(route('qms.problem-records.edit', $problem))->assertForbidden();
    $this->put(route('qms.problem-records.update', $problem), [])->assertForbidden();
    $this->patch(route('qms.problem-records.change-status', $problem), ['status' => 'completed'])->assertForbidden();

    expect($audit->fresh()->status)->toBe('scheduled')
        ->and($problem->fresh()->status)->toBe('open');
});
