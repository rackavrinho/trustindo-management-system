<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\WorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request, WorkspaceService $service): Response
    {
        $user = $this->actor($request);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['ACTIVE', 'WAITING', 'COMPLETED', 'ATTENTION'])]]);
        $query = $service->work($user);
        $counts = (clone $query)->selectRaw('status, count(*) as count')->groupBy('status')->pluck('count', 'status');
        $today = now('Asia/Jakarta')->startOfDay()->utc();
        $stats = ['active' => (int) ($counts['ACTIVE'] ?? 0), 'waiting' => (int) ($counts['WAITING'] ?? 0), 'attention' => (int) ($counts['ATTENTION'] ?? 0), 'completed' => (int) ($counts['COMPLETED'] ?? 0), 'completedToday' => (clone $query)->where('status', 'COMPLETED')->where('completed_at', '>=', $today)->where('completed_at', '<', $today->copy()->addDay())->count()];
        $demo = (clone $query)->where('is_demo', true)->exists();
        $items = $query->join('departments', 'departments.id', '=', 'work_items.department_id')->join('users', 'users.id', '=', 'work_items.assignee_id')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->whereLike('work_items.title', "%{$search}%")->orWhereLike('work_items.reference', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('work_items.status', $status))
            ->orderBy('work_items.due_at')->orderBy('work_items.id')
            ->select('work_items.*', 'departments.name as department', 'users.name as assignee')->paginate(10)->withQueryString();

        return Inertia::render('dashboard', ['items' => $items, 'stats' => $stats, 'departments' => $service->departments($user), 'filters' => $filters, 'hasDemo' => $demo]);
    }

    public function ai(Request $request, WorkspaceService $service): Response
    {
        return Inertia::render('ai', ['departments' => $service->departments($this->actor($request))]);
    }

    public function company(Request $request, WorkspaceService $service): Response
    {
        return Inertia::render('company', ['profile' => DB::table('company_profiles')->find(1), 'canEdit' => $service->canEdit($this->actor($request))]);
    }

    public function updateCompany(Request $request, WorkspaceService $service): RedirectResponse
    {
        abort_unless($service->canEdit($this->actor($request)), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'address' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url:https,http', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:80'],
            'registration_id' => ['nullable', 'string', 'max:80'], 'logo_url' => ['nullable', 'url:https', 'max:255'],
            'version' => ['required', 'integer', 'min:0'],
        ]);
        DB::transaction(function () use ($data, $request) {
            $old = DB::table('company_profiles')->lockForUpdate()->find(1);
            abort_unless($old instanceof \stdClass, 404);
            if ($old->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'Profil telah diperbarui pengguna lain. Muat ulang halaman.']);
            }
            $data['version']++;
            DB::table('company_profiles')->where('id', 1)->update([...$data, 'updated_at' => now()]);
            $this->audit($request, 'company.updated', 'company_profile', 1, ['version' => $old->version], ['version' => $data['version']]);
        });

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
