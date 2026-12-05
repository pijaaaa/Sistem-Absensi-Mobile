<?php

namespace App\Services\Dto;

class LatenessResult
{
    public function __construct(
        public readonly int $minutes,
        public readonly ?string $label,
        public readonly ?string $color,
        public readonly bool $countedLate,
    ) {}

    /**
     * Nilai late_level yang disimpan. Aturan yang tidak "dihitung telat" disimpan
     * sebagai green (toleransi), karena semua rekap menilai telat dari level ini.
     */
    public function level(): string
    {
        return $this->countedLate ? ($this->color ?? 'red') : 'green';
    }
}
