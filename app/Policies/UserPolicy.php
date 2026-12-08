<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $model): bool
    {
        return $this->viewAny($user)
            && $user->hasPermission('users.view');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->is_active
            && $user->hasRole('super_admin')
            && $user->hasPermission('users.create')
            && $user->hasPermission('roles.assign');
    }

    /**
     * Determine whether the user can update an employee.
     */
    public function update(User $user, User $model): bool
    {
        return $this->canManageEmployee($user, $model) && $user->hasPermission('users.update');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $model): bool
    {
        return $this->canManageEmployee($user, $model)
            && $this->isBusinessAccount($model)
            && $user->hasPermission('users.deactivate');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): bool
    {
        return $this->canManageEmployee($user, $model)
            && $model->trashed()
            && $this->isBusinessAccount($model)
            && $user->hasPermission('users.reactivate');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view any users.
     */
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->hasRole('super_admin')
            && $user->hasPermission('users.view');
    }

    /**
     * Determine whether the user can assign employee roles.
     */
    public function assignRoles(User $user, User $model): bool
    {
        return $this->canManageEmployee($user, $model)
            && $user->hasPermission('roles.assign');
    }

    /** Allow an active Super Admin with the existing user-update grant to reset business accounts only. */
    public function resetPassword(User $user, User $model): bool
    {
        return $this->canManageEmployee($user, $model)
            && $user->hasPermission('users.update')
            && ($model->hasRole('admin') || $model->hasRole('user'));
    }

    /**
     * Determine whether the user can manage the employee.
     */
    private function canManageEmployee(User $user, User $model): bool
    {
        return $user->is_active
            && $user->hasRole('super_admin')
            && $user->id !== $model->id
            && ! $model->roles()
                ->where(function ($query) {
                    $query->where('roles.is_system', true)
                        ->orWhere('roles.slug', 'super_admin');
                })
                ->exists();
    }

    private function isBusinessAccount(User $model): bool
    {
        $roles = $model->roles()->pluck('roles.slug')->all();

        return count($roles) === 1 && in_array($roles[0], ['admin', 'user'], true);
    }

    /**
     * Determine whether the user can deactivate an employee.
     */
    public function deactivate(User $user, User $model): bool
    {
        return $this->canManageEmployee($user, $model)
            && $user->hasPermission('users.deactivate');
    }

    /**
     * Determine whether the user can reactivate an employee.
     */
    public function reactivate(User $user, User $model): bool
    {
        return $this->canManageEmployee($user, $model)
            && $user->hasPermission('users.reactivate')
            && (! $model->restoration_review_required || $model->hasValidRestorationAccessConfiguration());
    }
}
