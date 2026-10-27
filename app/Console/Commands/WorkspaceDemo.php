<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class WorkspaceDemo extends Command
{
    protected $signature = 'trustindo:demo-work {email : Akun lokal penerima pekerjaan demo}';

    protected $description = 'Tambahkan empat pekerjaan demo untuk akun yang sudah ada (lokal saja)';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Data demo hanya tersedia pada environment local.');

            return self::FAILURE;
        }
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user || ! $user->is_active || ! $user->position?->department_id) {
            $this->error('Akun aktif harus memiliki jabatan dan departemen.');

            return self::FAILURE;
        }
        foreach (['ACTIVE', 'WAITING', 'COMPLETED', 'ATTENTION'] as $index => $status) {
            DB::table('work_items')->insertOrIgnore(['reference' => "DEMO-{$user->id}-{$index}", 'title' => ['Tinjau dokumen penawaran', 'Persetujuan permintaan', 'Verifikasi dokumen', 'Tindak lanjut pekerjaan'][$index], 'department_id' => $user->position->department_id, 'assignee_id' => $user->id, 'status' => $status, 'due_at' => now()->addDays($index), 'completed_at' => $status === 'COMPLETED' ? now() : null, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->info('Pekerjaan demo ditambahkan tanpa mengubah pekerjaan yang sudah ada.');

        return self::SUCCESS;
    }
}
