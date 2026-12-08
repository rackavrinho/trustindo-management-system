<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Position;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PositionManagementService
{
    public function __construct(private readonly PositionNameNormalizer $normalizer) {}

    public function resolve(int $departmentId, string $input): Position
    {
        $name = $this->normalizer->displayName($input);
        $normalizedName = $this->normalizer->normalize($name);

        if ($name === '' || mb_strlen($name) > 100 || preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
            throw ValidationException::withMessages(['position' => 'Jabatan wajib berisi 1–100 karakter dan setidaknya satu huruf atau angka.']);
        }

        return DB::transaction(function () use ($departmentId, $name, $normalizedName): Position {
            $department = Department::query()->whereKey($departmentId)->where('is_active', true)->lockForUpdate()->first();
            if (! $department instanceof Department) {
                throw ValidationException::withMessages(['department_id' => 'Departemen tidak aktif atau tidak tersedia.']);
            }

            $existing = Position::query()->where('department_id', $department->id)
                ->lockForUpdate()->get(['id', 'department_id', 'code', 'name', 'is_active', 'normalized_name'])
                ->first(fn (Position $candidate): bool => ($candidate->normalized_name ?: $this->normalizer->normalize($candidate->name)) === $normalizedName);

            if ($existing instanceof Position) {
                if (! $existing->is_active) {
                    throw ValidationException::withMessages(['position' => 'Jabatan dengan nama tersebut sudah ada tetapi nonaktif. Hubungi administrator untuk meninjau statusnya.']);
                }

                return $existing;
            }

            $position = new Position([
                'department_id' => $department->id,
                'code' => 'TMP'.Str::upper(Str::random(16)),
                'name' => $name,
                'is_active' => true,
            ]);
            $position->forceFill(['normalized_name' => $normalizedName])->save();

            $codeBase = 'M'.Str::upper(base_convert((string) $position->id, 10, 36));
            $code = $codeBase;
            for ($suffix = 1; Position::query()->where('code', $code)->exists(); $suffix++) {
                $code = Str::limit($codeBase, 18, '').'X'.base_convert((string) $suffix, 10, 36);
            }
            $position->forceFill(['code' => $code])->save();

            return $position;
        });
    }
}
