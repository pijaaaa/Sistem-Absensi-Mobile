<?php

namespace Tests\Unit;

use App\Exports\AttendanceRecapExport;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AttendanceRecapExportTest extends TestCase
{
    public function test_text_starting_with_equals_is_not_a_formula(): void
    {
        $raw = Excel::raw(new AttendanceRecapExport([
            ['=HYPERLINK("http://x","klik")', 'KRW-1', 'IT', 'Kantor', 3, 1, 0, 0, 0, 0, 0],
        ]), ExcelType::XLSX);

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $raw);
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame('s', $sheet->getCell('A2')->getDataType()); // teks, bukan formula
        $this->assertSame('=HYPERLINK("http://x","klik")', $sheet->getCell('A2')->getValue());
        $this->assertSame(3, $sheet->getCell('E2')->getValue()); // angka tetap angka
    }
}
