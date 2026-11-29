<?php

namespace App\Exports;

use App\Http\Controllers\Admin\ReportSaldoController;
use Generator;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class SaldoStudentCsvExport implements FromGenerator, WithHeadings, WithMapping, WithCustomCsvSettings
{
    protected Request $request;
    protected int $rowNumber = 0;

    public function __construct(?Request $request = null)
    {
        $this->request = $request ?? request();
    }

    public function generator(): Generator
    {
        $query = ReportSaldoController::buildSaldoHistoryQuery($this->request)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $page = 1;
        $perPage = 500;

        while (true) {
            $rows = (clone $query)->forPage($page, $perPage)->get();
            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                yield $row;
            }

            $page++;
            unset($rows);
        }
    }

    public function headings(): array
    {
        return SaldoStudentExport::tableHeadings();
    }

    public function map($row): array
    {
        $this->rowNumber++;
        return SaldoStudentExport::formatRow($row, $this->rowNumber);
    }

    public function getCsvSettings(): array
    {
        return [
            'delimiter' => ';',
            'enclosure' => '"',
            'line_ending' => "\r\n",
            'use_bom' => true,
            'include_separator_line' => false,
            'excel_compatibility' => false,
        ];
    }
}
