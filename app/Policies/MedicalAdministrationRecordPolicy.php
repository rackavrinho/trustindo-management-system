<?php

namespace App\Policies;

use App\Models\MedicalAdministrationRecord;
use App\Models\User;
use App\Services\MedicalRecordAuthorization;

class MedicalAdministrationRecordPolicy
{
    public function __construct(private readonly MedicalRecordAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, MedicalAdministrationRecord $record): bool
    {
        return $this->authorization->canViewRecord($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'create');
    }

    public function update(User $user, MedicalAdministrationRecord $record): bool
    {
        return $this->authorization->canUpdateRecord($user, $record);
    }
}
