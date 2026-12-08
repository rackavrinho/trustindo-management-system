<?php

namespace App\Policies;

use App\Models\InternalAudit;
use App\Models\User;
use App\Services\InternalAuditAuthorization;

class InternalAuditPolicy
{
    public function __construct(private readonly InternalAuditAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, InternalAudit $audit): bool
    {
        return $this->authorization->canViewAudit($user, $audit);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, InternalAudit $audit): bool
    {
        return $this->authorization->can($user, 'view')
            && $this->authorization->can($user, 'update')
            && $this->authorization->canAccessDepartment($user, $audit->department_id);
    }

    public function changeStatus(User $user, InternalAudit $audit): bool
    {
        return $this->authorization->can($user, 'view')
            && $this->authorization->can($user, 'change_status')
            && $this->authorization->canAccessDepartment($user, $audit->department_id);
    }
}
