<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

it('renders Indonesian breadcrumb and HTTP authorization and not found messages without changing status codes', function (): void {
    $this->get('/__kan99-missing-page')
        ->assertNotFound()
        ->assertSeeText('Halaman Tidak Ditemukan');

    Gate::define('kan99-denied-action', fn (): bool => false);
    Route::get('/__kan99-forbidden-action', function () {
        Gate::authorize('kan99-denied-action');

        return response('Allowed');
    });

    $this->get('/__kan99-forbidden-action')
        ->assertForbidden()
        ->assertSeeText('Anda tidak memiliki izin untuk melakukan tindakan ini.');

    $breadcrumbs = file_get_contents(resource_path('js/lib/page-breadcrumbs.ts'));
    $settingsOverview = file_get_contents(resource_path('js/components/settings-overview.tsx'));
    $appLayout = file_get_contents(resource_path('js/layouts/app-layout.tsx'));

    expect($breadcrumbs)
        ->toContain("title: 'Pengaturan'")
        ->toContain("? 'Pengaturan'")
        ->and($settingsOverview)
        ->toContain('<Head title="Pengaturan" />')
        ->toContain('Pengaturan')
        ->and($appLayout)
        ->toContain('aria-label="Pengaturan"')
        ->toContain('Pengaturan');
});
