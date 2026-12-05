<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class AttendanceRecapExport extends DefaultValueBinder implements FromArray, WithHeadings, WithCustomValueBinder
{
    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function __construct(private array $rows) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'Nama', 'NIP', 'Department', 'Lokasi', 'Hadir', 'Telat',
            'Alfa', 'Cuti', 'Sakit', 'Izin', 'Dinas',
        ];
    }

    /** Teks (nama, NIP, dll.) selalu ditulis sebagai teks, tidak pernah sebagai formula Excel. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
