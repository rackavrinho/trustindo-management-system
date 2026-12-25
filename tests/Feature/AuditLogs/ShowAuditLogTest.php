
<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    $this->admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->adminRole = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $this->adminRole->forceFill([
        'is_system' => true,
    ])->save();

    $this->permission = Permission::create([
        'name' => 'View Audit Logs',
        'slug' => 'audit_logs.view',
        'module' => 'audit_logs',
    ]);

    $this->adminRole->permissions()->attach($this->permission->id);
    $this->admin->roles()->attach($this->adminRole->id);

    $this->employee = User::factory()->create([
        'is_active' => true,
    ]);

    $this->log = AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'user.updated',
        'old_values' => [
            'name' => 'Old Name',
            'password' => 'must-not-be-exposed',
        ],
        'new_values' => [
            'name' => 'New Name',
            'password' => 'must-not-be-exposed',
        ],
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Pest Test',
    ]);
});

it('allows super admin to view audit log details', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $this->log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/show', false)
            ->where('log.id', $this->log->id)
            ->where('log.action', 'user.updated')
            ->where('log.actor.id', $this->admin->id)
            ->where('log.subject.id', $this->employee->id)
            ->where('log.subject.label', 'New Name · #'.$this->employee->id)
            ->where('log.old_values.name', 'Old Name')
            ->where('log.new_values.name', 'New Name')
            ->where('log.ip_address', '192.0.2.10')
            ->missing('log.old_values.password')
            ->missing('log.new_values.password')
            ->etc()
        );
});

it('shows customer changes and resolves the responsible user while preserving empty values', function () {
    $responsible = User::factory()->create(['name' => 'Customer Owner']);
    $customer = Customer::query()->create([
        'customer_code' => 'CUST-KAN86',
        'name' => 'PT KAN86 Updated',
        'responsible_user_id' => $responsible->id,
        'notes' => '',
    ]);
    $log = AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => $customer->getMorphClass(),
        'subject_id' => $customer->id,
        'action' => 'customer.updated',
        'old_values' => ['name' => 'PT KAN86 Old', 'notes' => null, 'responsible_user_id' => null],
        'new_values' => ['name' => 'PT KAN86 Updated', 'notes' => '', 'responsible_user_id' => $responsible->id],
        'ip_address' => '192.0.2.86',
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('log.subject.label', 'PT KAN86 Updated · #'.$customer->id)
            ->where('log.old_values.notes', null)
            ->where('log.new_values.notes', '')
            ->where('log.old_values.responsible_user_id', null)
            ->where('log.new_values.responsible_user_id', 'Customer Owner')
            ->where('log.ip_address', '192.0.2.86')
            ->etc()
        );
});

it('shows before and after descriptions for Problem Record updates', function () {
    $record = AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => 'problem_record',
        'subject_id' => 8721,
        'action' => 'problem_record.updated',
        'old_values' => ['problem_record_id' => 8721, 'description' => 'Deskripsi lama'],
        'new_values' => ['problem_record_id' => 8721, 'description' => 'Deskripsi terbaru', 'changed_fields' => ['description']],
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $record))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('log.old_values.description', 'Deskripsi lama')
            ->where('log.new_values.description', 'Deskripsi terbaru')
            ->where('log.new_values.changed_fields.0', 'description'));
});

it('maps recorded role ids to role names and falls back to the original id', function () {
    $role = Role::query()->create(['name' => 'Accounting User', 'slug' => 'accounting_user']);
    $log = AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'user.updated',
        'old_values' => ['role_ids' => [$role->id, 987654]],
        'new_values' => ['role_ids' => []],
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('log.old_values.role_ids.0', 'Accounting User')
            ->where('log.old_values.role_ids.1', 'ID 987654')
            ->where('log.new_values.role_ids', [])
            ->etc()
        );
});

it('maps department, position and customer purchase order references to readable names', function () {
    $department = Department::query()->create(['code' => 'AUDIT-OPS', 'name' => 'Operasional']);
    $position = Position::query()->create(['department_id' => $department->id, 'code' => 'AUDIT-PIC', 'name' => 'Koordinator Operasional', 'is_active' => true]);
    $customer = Customer::query()->create(['customer_code' => 'CUST-AUDIT-REF', 'name' => 'PT Referensi Audit']);
    $purchaseOrder = CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id,
        'external_po_number' => 'PO-AUDIT-001',
        'po_date' => '2026-12-01',
        'received_at' => now(),
        'currency' => 'IDR',
        'order_amount' => 100000,
        'status' => 'recorded',
        'customer_snapshot' => ['name' => $customer->name],
        'po_snapshot' => [],
    ]);
    $log = AuditLog::query()->create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'user.updated',
        'old_values' => [
            'department_id' => $department->id,
            'position_id' => $position->id,
            'position_title' => 'Koordinator Operasional',
        ],
        'new_values' => [
            'department_id' => 987654,
            'position_id' => 987655,
        ],
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('log.old_values.department_id', 'Operasional')
            ->where('log.old_values.position_id', 'Koordinator Operasional')
            ->where('log.new_values.department_id', 'ID 987654')
            ->where('log.new_values.position_id', 'ID 987655')
            ->etc());

    $referenceLog = AuditLog::query()->create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'customer_invoice.draft_created',
        'new_values' => [
            'invoice_uuid' => 'INV-AUDIT-REF',
            'customer_id' => $customer->id,
            'purchase_order_id' => $purchaseOrder->id,
            'draft_date' => '2026-12-01',
            'currency' => 'IDR',
            'total_amount' => '100000.00',
            'status' => 'draft',
        ],
    ]);

    $this->get(route('settings.audit-logs.show', $referenceLog))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('log.new_values.customer_id', 'PT Referensi Audit')
            ->where('log.new_values.purchase_order_id', 'PO-AUDIT-001')
            ->etc());
});

it('handles audit logs without an actor', function () {
    $systemLog = $this->log->replicate();

    $systemLog->actor_id = null;
    $systemLog->save();

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $systemLog))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/show', false)
            ->where('log.id', $systemLog->id)
            ->where('log.actor', null)
            ->etc()
        );
});

it('denies regular users even with audit view permission', function () {
    $role = Role::create([
        'name' => 'Sales Manager',
        'slug' => 'sales_manager',
    ]);

    $role->permissions()->attach($this->permission->id);

    $actor = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $actor->roles()->attach($role->id);

    $this->actingAs($actor)
        ->get(route('settings.audit-logs.show', $this->log))
        ->assertForbidden();
});

it('denies super admin without audit view permission', function () {
    $this->adminRole->permissions()->detach($this->permission->id);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $this->log))
        ->assertForbidden();
});

it('returns 404 for nonexistent audit logs', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', [
            'auditLog' => 999999,
        ]))
        ->assertNotFound();
});

it('requires authentication to view audit log details', function () {
    $this->get(route('settings.audit-logs.show', $this->log))
        ->assertRedirect(route('login'));
});
