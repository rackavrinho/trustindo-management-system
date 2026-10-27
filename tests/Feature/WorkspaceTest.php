<?php

use App\Models\AuditLog;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\WorkspaceSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(WorkspaceSeeder::class);
});

function workspaceUser(string $role, string $department = 'SALES'): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->forceFill(['position_id' => Position::where('code', $department.'_STAFF')->firstOrFail()->id])->save();
    $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

    return $user;
}

function workspaceItem(User $user, string $reference, string $status = 'ACTIVE', mixed $completedAt = null): void
{
    DB::table('work_items')->insert(['reference' => $reference, 'title' => $reference, 'department_id' => $user->position->department_id, 'assignee_id' => $user->id, 'status' => $status, 'due_at' => now(), 'completed_at' => $completedAt, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
}

test('dashboard scopes rows aggregates and agents on the server', function () {
    $staff = workspaceUser('user');
    $colleague = workspaceUser('user');
    $other = workspaceUser('user', 'ACC');
    $pic = workspaceUser('pic');
    $admin = workspaceUser('super_admin');
    workspaceItem($staff, 'OWN');
    workspaceItem($colleague, 'COLLEAGUE');
    workspaceItem($other, 'OTHER');
    $this->actingAs($staff)->get('/dashboard?department_id='.$other->position->department_id)->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')->has('items.data', 1)->where('items.data.0.reference', 'OWN')->where('stats.active', 1)->has('departments', 1));
    $this->actingAs($pic)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('items.data', 2)->where('stats.active', 2));
    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('items.data', 3)->where('stats.active', 3)->has('departments', 6));
});

test('dashboard respects Jakarta day boundary and search', function () {
    $this->travelTo(Carbon::parse('2026-10-27 02:00:00', 'UTC'));
    $user = workspaceUser('user');
    workspaceItem($user, 'TODAY', 'COMPLETED', '2026-10-26 17:00:00');
    workspaceItem($user, 'YESTERDAY', 'COMPLETED', '2026-10-26 16:59:59');
    $this->actingAs($user)->get('/dashboard?search=TODAY&status=COMPLETED')->assertInertia(fn (Assert $page) => $page->where('stats.completedToday', 1)->where('stats.completed', 2)->has('items.data', 1));
});

test('profile validates authorizes audits and rejects stale updates', function () {
    $staff = workspaceUser('user');
    $admin = workspaceUser('super_admin');
    $this->actingAs($staff)->put('/perusahaan/profil', ['name' => 'Changed', 'version' => 0])->assertForbidden();
    $this->actingAs($admin)->put('/perusahaan/profil', ['name' => 'PT Test', 'email' => 'invalid', 'version' => 0])->assertSessionHasErrors('email');
    $this->actingAs($admin)->put('/perusahaan/profil', ['name' => 'PT Test', 'version' => 0])->assertRedirect();
    $this->assertDatabaseHas('company_profiles', ['id' => 1, 'name' => 'PT Test', 'version' => 1]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'company.updated', 'actor_id' => $admin->id]);
    $this->put('/perusahaan/profil', ['name' => 'Stale', 'version' => 0])->assertSessionHasErrors('version');
    $this->assertDatabaseMissing('company_profiles', ['name' => 'Stale']);
});

test('template versions remain intact and stale or unauthorized writes fail', function () {
    $admin = workspaceUser('super_admin');
    $staff = workspaceUser('user');
    $id = DB::table('document_templates')->value('id');
    $this->actingAs($staff)->put('/dokumen/template/'.$id, ['heading' => 'No', 'version' => 0])->assertForbidden();
    $this->actingAs($admin)->put('/dokumen/template/'.$id, ['heading' => 'First', 'version' => 0])->assertRedirect();
    $this->put('/dokumen/template/'.$id, ['heading' => 'Second', 'version' => 1])->assertRedirect();
    $this->put('/dokumen/template/'.$id, ['heading' => 'Stale', 'version' => 1])->assertSessionHasErrors('version');
    expect(DB::table('document_template_versions')->where('document_template_id', $id)->count())->toBe(2);
    $this->actingAs($staff)->get('/dokumen/template/'.$id)->assertInertia(fn (Assert $page) => $page->component('templates/show')->where('canEdit', false)->where('versions.1.content.heading', 'First'));
});

test('all administrative Inertia components exist and unauthorized reads fail', function () {
    $admin = workspaceUser('super_admin');
    $staff = workspaceUser('user');
    foreach (['/settings/users' => 'settings/users/index', '/settings/users/'.$staff->id => 'settings/users/show', '/settings/audit-logs' => 'settings/audit-logs/index', '/settings/system' => 'settings/system/index'] as $url => $component) {
        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
        $this->actingAs($staff)->get($url)->assertForbidden();
    }
    $this->actingAs($staff)->get('/ai')->assertInertia(fn (Assert $page) => $page->component('ai')->has('departments', 1));
    $this->get('/perusahaan/profil')->assertInertia(fn (Assert $page) => $page->component('company')->where('canEdit', false));
});

test('company update rolls back when audit cannot be written', function () {
    $admin = workspaceUser('super_admin');
    AuditLog::creating(function () {
        throw new RuntimeException('Audit unavailable');
    });
    try {
        $this->actingAs($admin)->put('/perusahaan/profil', ['name' => 'Must roll back', 'version' => 0])->assertStatus(500);
        $this->assertDatabaseHas('company_profiles', ['id' => 1, 'version' => 0, 'name' => 'PT Trustindo Abadi Makmur']);
    } finally {
        AuditLog::flushEventListeners();
    }
});

test('inactive and unassigned users cannot bypass workspace access', function () {
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('items.data', 0)->has('departments', 0));
    $user->forceFill(['is_active' => false])->save();
    $this->actingAs($user)->get('/perusahaan/profil')->assertRedirect('/login');
});
