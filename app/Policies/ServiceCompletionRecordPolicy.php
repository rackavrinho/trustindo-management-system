<?php

namespace App\Policies;

use App\Models\ServiceCompletionRecord;
use App\Models\User;
use App\Services\ServiceCompletionAuthorization;

class ServiceCompletionRecordPolicy
{
    public function __construct(private readonly ServiceCompletionAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, ServiceCompletionRecord $record): bool
    {
        return $this->authorization->canView($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, ServiceCompletionRecord $record): bool
    {
        return false;
    }

    public function delete(User $user, ServiceCompletionRecord $record): bool
    {
        return false;
    }
}
