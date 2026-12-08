<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\WorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $profile = DB::table('company_profiles')->find(1);
        abort_unless($profile instanceof \stdClass, 404);

        return Inertia::render('company', [
            'profile' => $profile,
            'applicationName' => config('app.name'),
            'mainLogoUrl' => asset('brand/trustindo-logo-v2.jpeg'),
            'faviconUrl' => asset('favicon.svg'),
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
            'version' => ['required', 'integer', 'min:0'],
        ]);

        $newLogoPath = null;
        if ($request->hasFile('document_logo')) {
            $newLogoPath = $request->file('document_logo')->store('company/document-logos', 'public');
            abort_if($newLogoPath === false, 500, 'Logo dokumen gagal disimpan.');
        }

        try {
            $previousLogoPath = DB::transaction(function () use ($data, $request, $newLogoPath): ?string {
                $old = DB::table('company_profiles')->lockForUpdate()->find(1);
                abort_unless($old instanceof \stdClass, 404);
                if ($old->version !== (int) $data['version']) {
                    throw ValidationException::withMessages(['version' => 'Profil telah diperbarui pengguna lain. Muat ulang halaman.']);
                }

                unset($data['document_logo']);
                $data['version']++;
                if ($newLogoPath !== null) {
                    $data['document_logo_path'] = $newLogoPath;
                }

                DB::table('company_profiles')->where('id', 1)->update([...$data, 'updated_at' => now()]);
                $this->audit($request, 'company.updated', 'company_profile', 1, ['version' => $old->version], ['version' => $data['version']]);

                return is_string($old->document_logo_path) ? $old->document_logo_path : null;
            });
        } catch (\Throwable $exception) {
            if ($newLogoPath !== null) {
                Storage::disk('public')->delete($newLogoPath);
            }

            throw $exception;
        }

        if ($newLogoPath !== null && $previousLogoPath !== null && $previousLogoPath !== $newLogoPath
            && str_starts_with($previousLogoPath, 'company/document-logos/')
            && ! DB::table('company_profiles')->where('document_logo_path', $previousLogoPath)->exists()) {
            try {
                Storage::disk('public')->delete($previousLogoPath);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return back()->with('status', 'Profil perusahaan berhasil disimpan.');
    }

    public function templates(Request $request, WorkspaceService $service): Response
    {
        return Inertia::render('templates/index', ['templates' => DB::table('document_templates')->orderBy('id')->get(), 'canEdit' => $service->canEdit($this->actor($request))]);
    }

    public function template(int $template, Request $request, WorkspaceService $service): Response
    {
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
