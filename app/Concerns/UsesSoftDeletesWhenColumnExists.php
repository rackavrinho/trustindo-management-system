<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Keep pre-activation local schemas queryable while migrations are tested separately. */
trait UsesSoftDeletesWhenColumnExists
{
    use SoftDeletes {
        bootSoftDeletes as protected bootLaravelSoftDeletes;
    }

    public static function bootSoftDeletes(): void
    {
        $table = Str::snake(Str::pluralStudly(class_basename(static::class)));

        if (Schema::hasColumn($table, 'deleted_at')) {
            static::bootLaravelSoftDeletes();
        }
    }
}
