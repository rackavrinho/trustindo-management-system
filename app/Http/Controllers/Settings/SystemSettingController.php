<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    /**
     * Display configurable system settings.
     */
    public function index(SystemSettingService $service): Response
    {
        Gate::authorize('viewAny', SystemSetting::class);

        $definitions = config('system_settings.definitions', []);
        $settings = [];

        if (is_array($definitions)) {
            foreach ($definitions as $key => $definition) {
                if (! is_string($key) || ! is_array($definition)) {
                    continue;
                }

                $canExpose = ($definition['expose_value'] ?? false) === true;

                $settings[] = [
                    'key' => $key,
                    'type' => $definition['type'] ?? 'string',
                    'group' => $definition['group'] ?? 'general',
                    'description' => $definition['description'] ?? null,
                    'value' => $canExpose ? $service->get($key) : null,
                    'is_masked' => ! $canExpose,
                ];
            }
        }

        return Inertia::render('settings/system/index', [
            'canEdit' => Gate::allows('manage', SystemSetting::class),
            'settings' => $settings,
        ]);
    }

    /** Display the available third-party integration settings. */
    public function integrations(): Response
    {
        Gate::authorize('viewAny', SystemSetting::class);

        return Inertia::render('settings/integrations', [
            'canEdit' => Gate::allows('manage', SystemSetting::class),
            'fileStorage' => [
                'publicDiskDriver' => config('filesystems.disks.public.driver'),
                'publicStorageLinked' => is_link(public_path('storage')) && is_dir(public_path('storage')),
            ],
        ]);
    }

    /**
     * Update an allowed system setting.
     */
    public function update(Request $request, SystemSettingService $service): RedirectResponse
    {
        Gate::authorize('manage', SystemSetting::class);

        $definitions = config('system_settings.definitions', []);

        $allowedKeys = is_array($definitions)
            ? array_keys($definitions)
            : [];

        $data = $request->validate([
            'key' => [
                'required',
                'string',
                'max:150',
                Rule::in($allowedKeys),
            ],
            'value' => ['required', 'string'],
        ]);

        $actor = $request->user();

        if (! $actor instanceof User) {
            throw new AuthenticationException;
        }

        $service->set(
            $data['key'],
            $data['value'],
            $actor,
            $request
        );

        return back()->with(
            'status',
            'Konfigurasi sistem berhasil disimpan.'
        );
    }
}
