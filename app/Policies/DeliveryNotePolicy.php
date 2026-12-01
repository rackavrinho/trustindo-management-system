<?php

namespace App\Policies;

use App\Models\DeliveryNote;
use App\Models\User;
use App\Services\DeliveryNoteAuthorization;

class DeliveryNotePolicy
{
    public function __construct(private readonly DeliveryNoteAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, DeliveryNote $deliveryNote): bool
    {
        return $this->authorization->canView($user, $deliveryNote);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function createOperational(User $user): bool
    {
        return $this->authorization->canCreateOperational($user);
    }

    public function viewOperational(User $user, DeliveryNote $deliveryNote): bool
    {
        return $this->authorization->canViewOperational($user, $deliveryNote);
    }

    public function update(User $user, DeliveryNote $deliveryNote): bool
    {
        return false;
    }

    public function delete(User $user, DeliveryNote $deliveryNote): bool
    {
        return false;
    }
}
