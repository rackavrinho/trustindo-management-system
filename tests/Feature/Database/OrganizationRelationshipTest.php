<?php

use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('associates a position with its department', function () {
    $department = Department::create([
        'code' => 'SALES',
        'name' => 'Sales',
    ]);

    $position = Position::create([
        'department_id' => $department->id,
        'code' => 'SALES-MGR',
        'name' => 'Sales Manager',
    ]);

    expect($position->department->id)->toBe($department->id);
    expect($department->positions)->toHaveCount(1);
});

it('associates a user with a position and department', function () {
    $department = Department::create([
        'code' => 'HRGA',
        'name' => 'HR & GA',
    ]);

    $position = Position::create([
        'department_id' => $department->id,
        'code' => 'HR-STAFF',
        'name' => 'HR Staff',
    ]);

    $user = User::factory()->create([
        'position_id' => $position->id,
    ]);

    expect($user->position->id)->toBe($position->id);
    expect($user->position->department->id)->toBe($department->id);
    expect($position->users)->toHaveCount(1);
});
