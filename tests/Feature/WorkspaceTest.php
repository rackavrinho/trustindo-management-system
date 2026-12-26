<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\TradingCalculation;
use App\Models\User;
use Database\Seeders\WorkspaceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(WorkspaceSeeder::class);
});

function workspaceUser(string $role, string $department = 'SALES'): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $position = Position::query()->firstOrCreate(
        ['code' => 'WS-'.$department.'-STAFF'],
        [
            'department_id' => Department::query()->where('code', $department)->firstOrFail()->id,
            'name' => 'Workspace Test Staff',
            'is_active' => true,
        ]
    );
    $user->forceFill(['position_id' => $position->id])->save();
    $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

    return $user;
}

test('dashboard shows authorized live business counts and safe latest document activity', function () {
    $admin = workspaceUser('super_admin');
    $visibleCustomer = Customer::query()->create(['name' => 'Visible customer']);
    $deletedCustomer = Customer::query()->create(['name' => 'Deleted customer']);
    $deletedCustomer->delete();
    CustomerPurchaseOrder::query()->create([
        'customer_id' => $visibleCustomer->id,
        'external_po_number' => 'PO-DASHBOARD-001',
        'po_date' => '2026-12-08',
        'received_at' => now(),
        'currency' => 'IDR',
        'order_amount' => '999999.00',
        'status' => 'recorded',
        'received_by' => $admin->id,
        'customer_snapshot' => ['customer_id' => $visibleCustomer->id],
        'po_snapshot' => ['order_amount' => '999999.00'],
    ]);

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->where('summary.0.name', 'Sales & Marketing')
        ->where('summary.0.metrics.0.label', 'Customer')
        ->where('summary.0.metrics.0.count', 1)
        ->where('summary.0.metrics.2.count', 1)
        ->where('activities.0.type', 'PO Customer')
        ->where('activities.0.department', 'Sales & Marketing')
        ->where('activities.0.status', 'recorded')
        ->has('activities.0.updated_at')
        ->missing('activities.0.order_amount')
        ->missing('activities.0.po_snapshot')
        ->missing('items')
        ->missing('stats'));
});

test('dashboard includes visible Trading calculations in the Sales document count', function () {
    $admin = workspaceUser('super_admin');
    TradingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'created_by' => $admin->id,
        'transaction_name' => 'Trading dashboard test',
        'status' => 'draft',
        'currency' => 'IDR',
        'input_snapshot' => [],
        'items_snapshot' => ['items' => []],
        'costs_snapshot' => ['additional_costs' => []],
        'result_snapshot' => [],
        'total_capital' => '100.00',
        'markup_percent' => '25.0000',
        'markup_amount' => '25.00',
        'selling_price' => '125.00',
    ]);

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('summary.0.name', 'Sales & Marketing')
        ->where('summary.0.metrics.4.label', 'Trading')
        ->where('summary.0.metrics.4.count', 1));
});

test('dashboard restricts business summaries to the Admin module and Department scopes', function () {
    $admin = workspaceUser('admin');
    $salesDepartment = Department::query()->where('code', 'SALES')->firstOrFail();
    $admin->departmentAccessScopes()->attach($salesDepartment->id);
    $admin->configureModuleAccess(['dashboard', 'sales']);
    Customer::query()->create(['name' => 'Scoped customer']);

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->has('summary', 1)
        ->where('summary.0.name', 'Sales & Marketing')
        ->has('departments', 1)
        ->where('departments.0.id', $salesDepartment->id)
        ->missing('activities.0.amount')
        ->missing('medicalRecords'));
});

test('dashboard includes Trading calculations in the Sales summary', function () {
    $admin = workspaceUser('super_admin');
    TradingCalculation::query()->create([
        'calculation_uuid' => (string) \Illuminate\Support\Str::uuid(),
        'transaction_name' => 'Dashboard Trading fixture',
        'status' => 'draft',
        'currency' => 'IDR',
        'input_snapshot' => [],
        'items_snapshot' => [],
        'costs_snapshot' => [],
        'result_snapshot' => [],
        'total_capital' => '100.00',
        'markup_percent' => '10.0000',
        'markup_amount' => '10.00',
        'selling_price' => '110.00',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.0.name', 'Sales & Marketing')
        ->has('summary.0.metrics', fn (Assert $metrics) => $metrics
            ->where('4.label', 'Trading')
            ->where('4.count', 1)
            ->etc()));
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
            ->missing('applicationName')
            ->where('companyBranding.name', 'PT Trustindo Abadi Makmur')
            ->where('companyBranding.app_tagline', null)
            ->where('companyBranding.app_icon_url', asset('brand/trustindo-icon-blue-green.png'))
            ->where('companyBranding.favicon_url', asset('favicon.png?v=4'))
            ->where('mainLogoUrl', asset('brand/trustindo-logo-v2.jpeg'))
        );

    $faviconPng = UploadedFile::fake()->image('favicon-source.png', 32, 32);
    $faviconData = (string) file_get_contents($faviconPng->getPathname());
    $faviconIco = pack('vvv', 0, 1, 1)
        .pack('CCCCvvVV', 32, 32, 0, 0, 1, 32, strlen($faviconData), 22)
        .$faviconData;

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
        'app_icon' => UploadedFile::fake()->image('app-icon.png', 128, 128),
        'favicon' => UploadedFile::fake()->createWithContent('favicon.ico', $faviconIco),
        'version' => 0,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $profile = DB::table('company_profiles')->find(1);
    expect($profile->name)->toBe('PT Trustindo Abadi Makmur')
        ->and($profile->short_name)->toBe('TRUSTINDO')
        ->and($profile->address)->toBe('Karawang, Jawa Barat')
        ->and($profile->phone)->toBe('+62 812-3456-7890')
        ->and($profile->whatsapp)->toBe('+62 812-3456-7890')
        ->and($profile->email)->toBe('office@example.test')
        ->and($profile->app_tagline)->toBe('Control Center')
        ->and(str_starts_with($profile->app_icon_path, 'company/app-icons/'))->toBeTrue()
        ->and(str_starts_with($profile->favicon_path, 'company/favicons/'))->toBeTrue()
        ->and($profile->version)->toBe(1);
    Storage::disk('public')->assertExists($profile->document_logo_path);
    Storage::disk('public')->assertExists($profile->app_icon_path);
    Storage::disk('public')->assertExists($profile->favicon_path);

    $this->actingAs($admin)->get('/perusahaan/profil')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('profile.short_name', 'TRUSTINDO')
            ->where('profile.whatsapp', '+62 812-3456-7890')
            ->where('profile.app_tagline', 'Control Center')
            ->where('companyBranding.name', 'PT Trustindo Abadi Makmur')
            ->where('companyBranding.app_tagline', 'Control Center')
            ->where('companyBranding.app_icon_url', Storage::disk('public')->url($profile->app_icon_path))
            ->where('companyBranding.favicon_url', Storage::disk('public')->url($profile->favicon_path).'?v=1')
            ->where('companyBranding.favicon_type', 'image/x-icon')
            ->where('documentLogoUrl', Storage::disk('public')->url($profile->document_logo_path)));

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('companyBranding.name', 'PT Trustindo Abadi Makmur')
            ->where('companyBranding.app_tagline', 'Control Center'))
        ->assertSee(Storage::disk('public')->url($profile->favicon_path).'?v=1', false);

    $savedAppIconPath = $profile->app_icon_path;
    $savedFaviconPath = $profile->favicon_path;
    $savedDocumentLogoPath = $profile->document_logo_path;

    $this->actingAs($admin)->post('/perusahaan/profil', [
        '_method' => 'PUT',
        'name' => 'PT Trustindo Abadi Makmur',
        'app_tagline' => 'Control Center',
        'reset_app_icon' => '1',
        'reset_favicon' => '1',
        'version' => 1,
    ])->assertRedirect();

    $profile = DB::table('company_profiles')->find(1);
    expect($profile->name)->toBe('PT Trustindo Abadi Makmur')
        ->and($profile->app_icon_path)->toBeNull()
        ->and($profile->favicon_path)->toBeNull()
        ->and($profile->document_logo_path)->not->toBeNull();
    Storage::disk('public')->assertMissing($savedAppIconPath);
    Storage::disk('public')->assertMissing($savedFaviconPath);
    Storage::disk('public')->assertExists($savedDocumentLogoPath);

    $this->actingAs($admin)->get('/perusahaan/profil')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('companyBranding.name', 'PT Trustindo Abadi Makmur')
            ->where('companyBranding.app_tagline', 'Control Center')
            ->where('companyBranding.app_icon_url', asset('brand/trustindo-icon-blue-green.png'))
            ->where('companyBranding.favicon_url', asset('favicon.png?v=4')))
        ->assertSee(asset('favicon.png?v=4'), false);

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
        'app_icon' => UploadedFile::fake()->createWithContent('app-icon.png', 'not an image'),
        'favicon' => UploadedFile::fake()->createWithContent('favicon.png', 'not an image'),
        'version' => 0,
    ])->assertSessionHasErrors(['whatsapp', 'document_logo', 'app_icon', 'favicon']);

    $this->assertDatabaseHas('company_profiles', [
        'id' => 1,
        'name' => 'PT Trustindo Abadi Makmur',
        'version' => 0,
        'document_logo_path' => null,
    ]);
    $this->assertDatabaseMissing('audit_logs', ['action' => 'company.updated', 'actor_id' => $admin->id]);
});

test('oversized document logo explains the two megabyte limit', function () {
    $admin = workspaceUser('super_admin');

    $this->actingAs($admin)->put('/perusahaan/profil', [
        'name' => 'PT Trustindo Abadi Makmur',
        'version' => 0,
        'document_logo' => UploadedFile::fake()->image('logo.png', 100, 100)->size(2049),
    ])->assertSessionHasErrors([
        'document_logo' => 'Ukuran logo maksimal 2 MB.',
    ]);
});

test('replacing the company document logo deletes the previous unreferenced file', function () {
    $admin = workspaceUser('super_admin');
    Storage::fake('public');
    $previousLogo = 'company/document-logos/previous-logo.png';
    Storage::disk('public')->put($previousLogo, 'old logo');
    DB::table('company_profiles')->where('id', 1)->update(['document_logo_path' => $previousLogo]);

    $this->actingAs($admin)->put('/perusahaan/profil', [
        'name' => 'PT Trustindo Abadi Makmur',
        'document_logo' => UploadedFile::fake()->image('replacement-logo.png', 300, 100),
        'version' => 0,
    ])->assertRedirect();

    $newPath = DB::table('company_profiles')->where('id', 1)->value('document_logo_path');
    expect($newPath)->not->toBe($previousLogo);
    Storage::disk('public')->assertMissing($previousLogo);
    Storage::disk('public')->assertExists($newPath);
});

test('replacing a logo preserves the old file while another profile still references it', function () {
    $admin = workspaceUser('super_admin');
    Storage::fake('public');
    $sharedLogo = 'company/document-logos/shared-logo.png';
    Storage::disk('public')->put($sharedLogo, 'shared logo');
    DB::table('company_profiles')->where('id', 1)->update(['document_logo_path' => $sharedLogo]);
    DB::table('company_profiles')->insert([
        'id' => 2,
        'name' => 'Referenced Profile Fixture',
        'document_logo_path' => $sharedLogo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($admin)->put('/perusahaan/profil', [
        'name' => 'PT Trustindo Abadi Makmur',
        'document_logo' => UploadedFile::fake()->image('replacement-logo.png', 300, 100),
        'version' => 0,
    ])->assertRedirect();

    Storage::disk('public')->assertExists($sharedLogo);
    expect(DB::table('company_profiles')->where('document_logo_path', $sharedLogo)->count())->toBe(1);
});

test('logo cleanup failure does not break the newly saved company logo', function () {
    $admin = workspaceUser('super_admin');
    Storage::fake('public');
    $previousLogo = 'company/document-logos/previous-logo.png';
    Storage::disk('public')->put($previousLogo, 'old logo');
    DB::table('company_profiles')->where('id', 1)->update(['document_logo_path' => $previousLogo]);

    $disk = Mockery::mock(Storage::disk('public'))->makePartial();
    $disk->shouldReceive('delete')->once()->with($previousLogo)->andThrow(new RuntimeException('Simulated cleanup failure'));
    Storage::set('public', $disk);

    $this->actingAs($admin)->put('/perusahaan/profil', [
        'name' => 'PT Trustindo Abadi Makmur',
        'document_logo' => UploadedFile::fake()->image('replacement-logo.png', 300, 100),
        'version' => 0,
    ])->assertRedirect();

    $newPath = DB::table('company_profiles')->where('id', 1)->value('document_logo_path');
    expect($newPath)->not->toBe($previousLogo);
    Storage::disk('public')->assertExists($newPath);
    Storage::disk('public')->assertExists($previousLogo);
});

test('template versions remain intact and stale or unauthorized writes fail', function () {
    $admin = workspaceUser('super_admin');
    $staff = workspaceUser('user');
    $id = DB::table('document_templates')->value('id');
    $this->actingAs($staff)->put('/dokumen/template/'.$id, ['heading' => 'No', 'version' => 0])->assertForbidden();
    $this->get('/dokumen/template/'.$id)->assertForbidden();
    $this->actingAs($admin)->put('/dokumen/template/'.$id, ['heading' => 'First', 'version' => 0])->assertRedirect();
    $this->put('/dokumen/template/'.$id, ['heading' => 'Second', 'version' => 1])->assertRedirect();
    $this->put('/dokumen/template/'.$id, ['heading' => 'Stale', 'version' => 1])->assertSessionHasErrors('version');
    expect(DB::table('document_template_versions')->where('document_template_id', $id)->count())->toBe(2);
    $this->actingAs($admin)->get('/dokumen/template/'.$id)->assertInertia(fn (Assert $page) => $page->component('templates/show')->where('canEdit', true)->where('versions.1.content.heading', 'First'));
});

test('all administrative Inertia components exist and unauthorized reads fail', function () {
    $admin = workspaceUser('super_admin');
    $departmentAdmin = workspaceUser('admin');
    $staff = workspaceUser('user');
    foreach (['/settings/users' => 'settings/users/index', '/settings/users/'.$staff->id => 'settings/users/show', '/settings/audit-logs' => 'settings/audit-logs/index', '/settings/system' => 'settings/system/index'] as $url => $component) {
        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
        $this->actingAs($staff)->get($url)->assertForbidden();
    }
    $this->actingAs($admin)->get('/perusahaan/profil')->assertOk()->assertInertia(fn (Assert $page) => $page->component('company'));
    $this->actingAs($admin)->get('/dokumen/template')->assertOk()->assertInertia(fn (Assert $page) => $page->component('templates/index'));
    $this->actingAs($departmentAdmin)->get('/perusahaan/profil')->assertForbidden()->assertDontSee('PT Trustindo Abadi Makmur');
    $this->actingAs($departmentAdmin)->get('/dokumen/template')->assertForbidden()->assertDontSee('Quotation');
    $this->actingAs($staff)->get('/perusahaan/profil')->assertForbidden();
    $this->actingAs($staff)->get('/dokumen/template')->assertForbidden();
    $this->actingAs($staff)->get('/ai')->assertNotFound();

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('auth.canViewSettings', true));
    $this->actingAs($departmentAdmin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('auth.canViewSettings', false));
    $this->actingAs($staff)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('auth.canViewSettings', false));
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
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('summary', [])
        ->where('activities', [])
        ->where('departments', []));
    $user->forceFill(['is_active' => false])->save();
    $this->actingAs($user)->get('/perusahaan/profil')->assertRedirect('/login');
});
