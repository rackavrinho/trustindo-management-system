<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\WorkspaceService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request, WorkspaceService $service): Response
    {
        $user = $this->actor($request);
        abort_unless($user->hasModuleAccess('dashboard'), 403);
        $businessSummary = $service->businessSummary($user);

        return Inertia::render('dashboard', [
            ...$businessSummary,
            'departments' => $service->departments($user),
        ]);
    }

    public function ai(Request $request, WorkspaceService $service): Response
    {
        abort(404, 'AI Manager belum tersedia.');
    }

    public function company(Request $request, WorkspaceService $service): Response
    {
        abort_unless($request->user()?->can('viewAny', SystemSetting::class), 403);
        $profile = DB::table('company_profiles')->find(1);
        abort_unless($profile instanceof \stdClass, 404);

        return Inertia::render('company', [
            'profile' => $profile,
            'mainLogoUrl' => asset('brand/trustindo-logo-v2.jpeg'),
            'documentLogoUrl' => $profile->document_logo_path !== null
                ? Storage::disk('public')->url($profile->document_logo_path)
                : asset('brand/trustindo-logo-v2.jpeg'),
            'canEdit' => $service->canEdit($this->actor($request)),
        ]);
    }

    public function updateCompany(Request $request, WorkspaceService $service): RedirectResponse
    {
        abort_unless($service->canEdit($this->actor($request)), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^\\+?[0-9 ()-]+$/'],
            'whatsapp' => ['nullable', 'string', 'max:40', 'regex:/^\\+?[0-9 ()-]+$/'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'registration_id' => ['nullable', 'string', 'max:80'],
            'logo_url' => ['nullable', 'url:https', 'max:255'],
            'app_tagline' => ['nullable', 'string', 'max:160'],
            'document_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=2400,max_height=1200'],
            'app_icon' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=32,min_height=32,max_width=1024,max_height=1024'],
            'favicon' => ['nullable', 'file', 'max:1024', function (string $attribute, mixed $file, Closure $fail): void {
                if (! $file instanceof UploadedFile || ! $file->isValid()) {
                    $fail('File favicon tidak valid.');

                    return;
                }

                $extension = strtolower($file->getClientOriginalExtension());
                $mimeType = $file->getMimeType();
                $image = @getimagesize($file->getPathname());
                $expectedType = $extension === 'png'
                    ? IMAGETYPE_PNG
                    : ($extension === 'ico' && defined('IMAGETYPE_ICO') ? IMAGETYPE_ICO : null);
                $allowedMimes = $extension === 'png'
                    ? ['image/png']
                    : ['application/ico', 'image/vnd.microsoft.icon', 'image/x-icon'];

                if ($expectedType === null || ! in_array($mimeType, $allowedMimes, true)
                    || ! is_array($image) || $image[2] !== $expectedType) {
                    $fail('Favicon harus berupa gambar PNG atau ICO yang valid.');

                    return;
                }

                $width = (int) $image[0];
                $height = (int) $image[1];
                if ($width < 16 || $height < 16 || $width > 512 || $height > 512 || $width !== $height) {
                    $fail('Dimensi favicon harus persegi dengan ukuran 16–512 piksel.');
                }
            }],
            'reset_app_icon' => ['nullable', 'boolean'],
            'reset_favicon' => ['nullable', 'boolean'],
            'version' => ['required', 'integer', 'min:0'],
        ], [
            'document_logo.uploaded' => 'Upload logo gagal. Pastikan ukuran file tidak lebih dari 2 MB.',
            'document_logo.max' => 'Ukuran logo maksimal 2 MB.',
            'app_icon.uploaded' => 'Upload ikon aplikasi gagal. Pastikan ukuran file tidak lebih dari 2 MB.',
            'favicon.uploaded' => 'Upload favicon gagal. Pastikan ukuran file tidak lebih dari 1 MB.',
        ]);

        $pathDirectories = [
            'document_logo_path' => ['input' => 'document_logo', 'directory' => 'company/document-logos'],
            'app_icon_path' => ['input' => 'app_icon', 'directory' => 'company/app-icons'],
            'favicon_path' => ['input' => 'favicon', 'directory' => 'company/favicons'],
        ];
        $newPaths = [];
        try {
            foreach ($pathDirectories as $column => $configuration) {
                if (! $request->hasFile($configuration['input'])) {
                    continue;
                }

                $path = $request->file($configuration['input'])->store($configuration['directory'], 'public');
                abort_if($path === false, 500, 'File branding gagal disimpan.');
                $newPaths[$column] = $path;
            }

            $paths = DB::transaction(function () use ($data, $request, $newPaths, $pathDirectories): array {
                $old = DB::table('company_profiles')->lockForUpdate()->find(1);
                abort_unless($old instanceof \stdClass, 404);
                if ($old->version !== (int) $data['version']) {
                    throw ValidationException::withMessages(['version' => 'Profil telah diperbarui pengguna lain. Muat ulang halaman.']);
                }

                $resetColumns = [
                    'app_icon_path' => filter_var($data['reset_app_icon'] ?? false, FILTER_VALIDATE_BOOL),
                    'favicon_path' => filter_var($data['reset_favicon'] ?? false, FILTER_VALIDATE_BOOL),
                ];
                unset($data['document_logo'], $data['app_icon'], $data['favicon'], $data['reset_app_icon'], $data['reset_favicon']);
                $data['version']++;

                $previousPaths = [];
                $currentPaths = [];
                foreach ($pathDirectories as $column => $configuration) {
                    $previousPaths[$column] = is_string($old->{$column} ?? null) ? $old->{$column} : null;
                    $currentPaths[$column] = $newPaths[$column]
                        ?? (($resetColumns[$column] ?? false) ? null : $previousPaths[$column]);
                    if (array_key_exists($column, $newPaths) || ($resetColumns[$column] ?? false)) {
                        $data[$column] = $currentPaths[$column];
                    }
                }

                DB::table('company_profiles')->where('id', 1)->update([...$data, 'updated_at' => now()]);
                $this->audit($request, 'company.updated', 'company_profile', 1, ['version' => $old->version], ['version' => $data['version']]);

                return ['previous' => $previousPaths, 'current' => $currentPaths];
            });
        } catch (\Throwable $exception) {
            foreach ($newPaths as $path) {
                try {
                    Storage::disk('public')->delete($path);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }

        foreach ($pathDirectories as $column => $configuration) {
            $previousPath = $paths['previous'][$column] ?? null;
            $currentPath = $paths['current'][$column] ?? null;
            if ($previousPath !== null && $previousPath !== $currentPath) {
                $this->deleteUnreferencedBrandingFile($previousPath, $configuration['directory']);
            }
        }

        return back()->with('status', 'Profil perusahaan berhasil disimpan.');
    }

    private function deleteUnreferencedBrandingFile(string $path, string $directory): void
    {
        if (! str_starts_with($path, $directory.'/')) {
            return;
        }

        $isReferenced = DB::table('company_profiles')->where(function ($query) use ($path): void {
            $query->where('document_logo_path', $path)
                ->orWhere('app_icon_path', $path)
                ->orWhere('favicon_path', $path);
        })->exists();

        if ($isReferenced) {
            return;
        }

        try {
            Storage::disk('public')->delete($path);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function templates(Request $request, WorkspaceService $service): Response
    {
        abort_unless($request->user()?->can('viewAny', SystemSetting::class), 403);

        return Inertia::render('templates/index', ['templates' => DB::table('document_templates')->orderBy('id')->get(), 'canEdit' => $service->canEdit($this->actor($request))]);
    }

    public function template(int $template, Request $request, WorkspaceService $service): Response
    {
        abort_unless($request->user()?->can('viewAny', SystemSetting::class), 403);
        $record = DB::table('document_templates')->find($template);
        abort_if($record === null, 404);
        $versions = DB::table('document_template_versions')->where('document_template_id', $template)->orderByDesc('version')->get()->map(function ($version) {
            $version->content = json_decode($version->content, true, 512, JSON_THROW_ON_ERROR);

            return $version;
        });

        return Inertia::render('templates/show', ['template' => $record, 'versions' => $versions, 'canEdit' => $service->canEdit($this->actor($request))]);
    }

    public function updateTemplate(int $template, Request $request, WorkspaceService $service): RedirectResponse
    {
        abort_unless($service->canEdit($this->actor($request)), 403);
        $data = $request->validate(['version' => ['required', 'integer', 'min:0'], 'heading' => ['required', 'string', 'max:200'], 'introduction' => ['nullable', 'string', 'max:4000'], 'footer' => ['nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($template, $data, $request) {
            $record = DB::table('document_templates')->lockForUpdate()->find($template);
            abort_unless($record instanceof \stdClass, 404);
            if ($record->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'Versi berubah. Muat ulang sebelum menyimpan.']);
            }
            $next = $record->version + 1;
            DB::table('document_template_versions')->insert(['document_template_id' => $template, 'version' => $next, 'content' => json_encode(['heading' => $data['heading'], 'introduction' => $data['introduction'] ?? '', 'footer' => $data['footer'] ?? ''], JSON_THROW_ON_ERROR), 'created_by' => $this->actor($request)->id, 'created_at' => now()]);
            DB::table('document_templates')->where('id', $template)->update(['version' => $next, 'updated_at' => now()]);
            $this->audit($request, 'template.version_created', 'document_template', $template, ['version' => $record->version], ['version' => $next]);
        });

        return back()->with('status', 'Versi draft baru berhasil disimpan.');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active, 403);

        return $user;
    }

    /** @param array<string, int> $old
     * @param  array<string, int>  $new
     */
    private function audit(Request $request, string $action, string $type, int $id, array $old, array $new): void
    {
        AuditLog::create(['actor_id' => $this->actor($request)->id, 'action' => $action, 'subject_type' => $type, 'subject_id' => $id, 'old_values' => $old, 'new_values' => $new, 'ip_address' => $request->ip(), 'user_agent' => substr($request->userAgent() ?? '', 0, 500)]);
    }
}
