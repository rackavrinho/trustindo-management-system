<?php

use App\Models\AuditLog;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\WorkspaceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
    $staff->configureModuleAccess(['dashboard', 'sales']);
    $colleague->configureModuleAccess(['dashboard', 'sales']);
    $other->configureModuleAccess(['dashboard', 'accounting']);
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
    $user->configureModuleAccess(['dashboard', 'sales']);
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

test('company profile saves the requested identity and document branding fields without changing current application branding', function () {
    $admin = workspaceUser('super_admin');
    Storage::fake('public');
    $brandingBefore = [
        'application_name' => config('app.name'),
        'system_company_name' => DB::table('system_settings')->where('key', 'app.company_name')->value('value'),
        'logo_hash' => hash_file('sha256', public_path('brand/trustindo-logo-v2.jpeg')),
        'favicon_svg_hash' => hash_file('sha256', public_path('favicon.svg')),
        'favicon_ico_hash' => hash_file('sha256', public_path('favicon.ico')),
    ];

    $this->actingAs($admin)->get('/perusahaan/profil')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('company')
            ->where('profile.name', 'PT Trustindo Abadi Makmur')
            ->where('profile.short_name', null)
            ->where('applicationName', $brandingBefore['application_name'])
            ->where('mainLogoUrl', asset('brand/trustindo-logo-v2.jpeg'))
            ->where('faviconUrl', asset('favicon.svg')));

    $this->actingAs($admin)->post('/perusahaan/profil', [
        '_method' => 'PUT',
        'name' => 'PT Trustindo Abadi Makmur',
        'short_name' => 'TRUSTINDO',
        'address' => 'Karawang, Jawa Barat',
        'phone' => '+62 812-3456-7890',
        'whatsapp' => '+62 812-3456-7890',
        'email' => 'office@example.test',
        'website' => 'https://example.test',
        'tax_id' => '01.234.567.8-999.000',
        'registration_id' => 'NIB-123',
        'logo_url' => null,
        'app_tagline' => 'Control Center',
        'document_logo' => UploadedFile::fake()->image('document-logo.png', 300, 100),
        'version' => 0,
    ])->assertRedirect();

    $profile = DB::table('company_profiles')->find(1);
    expect($profile->name)->toBe('PT Trustindo Abadi Makmur')
        ->and($profile->short_name)->toBe('TRUSTINDO')
        ->and($profile->address)->toBe('Karawang, Jawa Barat')
        ->and($profile->phone)->toBe('+62 812-3456-7890')
        ->and($profile->whatsapp)->toBe('+62 812-3456-7890')
        ->and($profile->email)->toBe('office@example.test')
        ->and($profile->app_tagline)->toBe('Control Center')
        ->and($profile->version)->toBe(1);
    Storage::disk('public')->assertExists($profile->document_logo_path);

    $this->actingAs($admin)->get('/perusahaan/profil')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('profile.short_name', 'TRUSTINDO')
            ->where('profile.whatsapp', '+62 812-3456-7890')
            ->where('profile.app_tagline', 'Control Center')
            ->where('documentLogoUrl', Storage::disk('public')->url($profile->document_logo_path)));

    expect(config('app.name'))->toBe($brandingBefore['application_name'])
        ->and(DB::table('system_settings')->where('key', 'app.company_name')->value('value'))->toBe($brandingBefore['system_company_name'])
        ->and(hash_file('sha256', public_path('brand/trustindo-logo-v2.jpeg')))->toBe($brandingBefore['logo_hash'])
        ->and(hash_file('sha256', public_path('favicon.svg')))->toBe($brandingBefore['favicon_svg_hash'])
        ->and(hash_file('sha256', public_path('favicon.ico')))->toBe($brandingBefore['favicon_ico_hash']);

    $this->assertDatabaseHas('audit_logs', ['action' => 'company.updated', 'actor_id' => $admin->id]);
});

test('company profile rejects invalid WhatsApp and document logo uploads without changing stored values', function () {
    $admin = workspaceUser('super_admin');

    $this->actingAs($admin)->post('/perusahaan/profil', [
        '_method' => 'PUT',
        'name' => 'PT Trustindo Abadi Makmur',
        'whatsapp' => 'not-a-phone',
        'document_logo' => UploadedFile::fake()->create('document-logo.pdf', 100, 'application/pdf'),
        'version' => 0,
    ])->assertSessionHasErrors(['whatsapp', 'document_logo']);

    $this->assertDatabaseHas('company_profiles', [
        'id' => 1,
        'name' => 'PT Trustindo Abadi Makmur',
        'version' => 0,
        'document_logo_path' => null,
    ]);
    $this->assertDatabaseMissing('audit_logs', ['action' => 'company.updated', 'actor_id' => $admin->id]);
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
    $this->actingAs($staff)->get('/ai')->assertNotFound();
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
