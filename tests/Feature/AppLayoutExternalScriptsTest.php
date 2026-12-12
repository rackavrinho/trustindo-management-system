<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('does not include the Figma capture script on public, dashboard, or business pages', function () {
    $this->withoutVite();

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('https://mcp.figma.com/mcp/html-to-design/capture.js');

    $this->seed(RbacSeeder::class);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->roles()->attach(Role::query()->where('slug', 'super_admin')->firstOrFail());

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('https://mcp.figma.com/mcp/html-to-design/capture.js');
    $this->get(route('sales.customers.index'))
        ->assertOk()
        ->assertDontSee('https://mcp.figma.com/mcp/html-to-design/capture.js');
});
