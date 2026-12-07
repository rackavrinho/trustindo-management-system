<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkspaceService
{
    public function work(User $user): Builder
    {
        $query = DB::table('work_items');
        if (! $user->hasRole('super_admin')) {
            $query->whereIn('work_items.department_id', $user->departmentAccessIds() ?: [-1]);
            if (! $user->hasPermission('dashboard.view_department')) {
                $query->where('work_items.assignee_id', $user->id);
            }
        }

        return $query;
    }

    /** @return Collection<int, Department> */
    public function departments(User $user): Collection
    {
        return Department::query()->where('is_active', true)
            ->when(! $user->hasRole('super_admin'), fn ($query) => $query->whereIn('departments.id', $user->departmentAccessIds() ?: [-1]))
            ->orderBy('name')->get(['id', 'name']);
    }

    public function canEdit(User $user): bool
    {
        return $user->is_active && $user->hasRole('super_admin') && $user->hasPermission('settings.update');
    }
}
