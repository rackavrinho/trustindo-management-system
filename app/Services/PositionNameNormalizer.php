<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use Normalizer;

class PositionNameNormalizer
{
    public function normalize(string $name): string
    {
        $name = trim($name);

        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($name, Normalizer::FORM_KC);
            if (is_string($normalized)) {
                $name = $normalized;
            }
        }

        $collapsed = preg_replace('/[\p{Z}\s]+/u', ' ', $name);
        if (! is_string($collapsed)) {
            throw ValidationException::withMessages(['position' => 'Nama jabatan tidak valid.']);
        }

        return mb_strtolower(trim($collapsed));
    }

    public function displayName(string $name): string
    {
        $trimmed = trim($name);
        $collapsed = preg_replace('/[\p{Z}\s]+/u', ' ', $trimmed);

        if (! is_string($collapsed)) {
            throw ValidationException::withMessages(['position' => 'Nama jabatan tidak valid.']);
        }

        return trim($collapsed);
    }
}
