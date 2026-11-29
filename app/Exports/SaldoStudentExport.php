<?php

namespace App\Exports;

use App\Http\Controllers\Admin\ReportSaldoController;
use App\Models\Classroom;
use App\Models\Outlet;
use App\Models\SaldoHistory;
use App\Models\School;
use Carbon\Carbon;
use Generator;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SaldoStudentExport extends DefaultValueBinder implements
    FromGenerator,
    WithHeadings,
    WithMapping,
    WithColumnFormatting,
    WithColumnWidths,
    WithCustomStartCell,
    WithTitle,
    WithStyles,
    WithEvents,
    WithCustomValueBinder
{
    protected Request $request;
    protected int $rowNumber = 0;
    protected array $summary = [
        'total_topup' => 0.0,
        'total_pengurangan' => 0.0,
        'saldo_tersedia' => 0.0,
    ];

    public function __construct(?Request $request = null)
    {
        $this->request = $request ?? request();
        $this->summary = ReportSaldoController::computeSummaryTotals($this->request);
    }

    public static function tableHeadings(): array
    {
        return [
            'No',
            'Tanggal & Waktu',
            'NIS',
            'Nama Siswa',
            'Kelas',
            'Outlet',
            'Nominal (Rp)',
            'Status',
            'Saldo Awal (Rp)',
            'Saldo Akhir (Rp)',
            'Keterangan',
        ];
    }

    public static function formatRow(SaldoHistory $row, int $rowNumber): array
    {
        $signedAmount = $row->type === SaldoHistory::TYPE_IN
            ? (float) $row->amount
            : -abs((float) $row->amount);

        return [
            $rowNumber,
            $row->created_at ? Carbon::parse($row->created_at)->format('d/m/Y H:i:s') : '-',
            (string) ($row->student?->nis ?? '-'),
            $row->student?->name ?? '-',
            $row->student?->classroom?->name ?? '-',
            $row->outlet?->name ?? '-',
            $signedAmount,
            $row->status ?? '-',
            $row->balance_before !== null ? (float) $row->balance_before : 0.0,
            $row->balance_after !== null ? (float) $row->balance_after : 0.0,
            $row->description ?? '-',
        ];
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
        return self::tableHeadings();
    }

    public function map($row): array
    {
        $this->rowNumber++;
        return self::formatRow($row, $this->rowNumber);
    }

    public function bindValue(Cell $cell, $value): bool
    {
        // Paksa kolom C (NIS) pada baris data sebagai string agar tidak berubah jadi scientific notation
        if ($cell->getColumn() === 'C' && $cell->getRow() >= 8) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT,
            'G' => '[Color10]+#,##0;[Red]-#,##0;0',
            'I' => '#,##0',
            'J' => '#,##0',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 7,
            'B' => 20,
            'C' => 16,
            'D' => 28,
            'E' => 12,
            'F' => 18,
            'G' => 18,
            'H' => 12,
            'I' => 18,
            'J' => 18,
            'K' => 42,
        ];
    }

    public function title(): string
    {
        return 'Data Saldo Santri';
    }

    public function startCell(): string
    {
        return 'A7';
    }

    public function styles(Worksheet $sheet)
    {
        return [];
    }

    protected function buildFilterSubtitle(): string
    {
        $start = $this->request->filled('start_date')
            ? Carbon::parse($this->request->start_date)->locale('id')->translatedFormat('d M Y')
            : null;
        $end = $this->request->filled('end_date')
            ? Carbon::parse($this->request->end_date)->locale('id')->translatedFormat('d M Y')
            : null;

        if ($start && $end) {
            $periode = ($start === $end) ? $start : "{$start} s/d {$end}";
        } elseif ($start) {
            $periode = "Mulai {$start}";
        } elseif ($end) {
            $periode = "s/d {$end}";
        } else {
            $periode = 'Semua Periode';
        }

        $outletName = $this->request->filled('outlet_id')
            ? (Outlet::where('id', $this->request->outlet_id)->value('name') ?? '-')
            : 'Semua Outlet';

        $schoolName = $this->request->filled('school_id')
            ? (School::where('id', $this->request->school_id)->value('name') ?? '-')
            : 'Semua Lembaga';

        $classroomName = $this->request->filled('classroom_id')
            ? (Classroom::where('id', $this->request->classroom_id)->value('name') ?? '-')
            : 'Semua Kelas';

        $printedAt = Carbon::now()->format('d/m/Y H:i');

        return "Periode: {$periode}  |  Outlet: {$outletName}  |  Lembaga: {$schoolName}  |  Kelas: {$classroomName}  |  Dicetak: {$printedAt}";
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                // 1. Judul Laporan (Row 1)
                $sheet->mergeCells('A1:K1');
                $sheet->setCellValue('A1', 'LAPORAN TRANSAKSI SALDO SANTRI');
                $sheet->getRowDimension(1)->setRowHeight(28);
                $sheet->getStyle('A1:K1')->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'size' => 14,
                        'color' => ['rgb' => 'FFFFFF'],
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '1E3A8A'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                // 2. Info Filter Aktif (Row 2)
                $sheet->mergeCells('A2:K2');
                $sheet->setCellValue('A2', $this->buildFilterSubtitle());
                $sheet->getRowDimension(2)->setRowHeight(20);
                $sheet->getStyle('A2:K2')->applyFromArray([
                    'font' => [
                        'size' => 10,
                        'italic' => true,
                        'color' => ['rgb' => '334155'],
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F1F5F9'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                $sheet->getRowDimension(3)->setRowHeight(8);

                // 3. Ringkasan 3 KPI (Row 4-5)
                $sheet->mergeCells('A4:C4');
                $sheet->mergeCells('A5:C5');
                $sheet->setCellValue('A4', 'TOTAL TOPUP SALDO');
                $sheet->setCellValue('A5', $this->summary['total_topup']);

                $sheet->mergeCells('D4:G4');
                $sheet->mergeCells('D5:G5');
                $sheet->setCellValue('D4', 'TOTAL PENGURANGAN SALDO');
                $sheet->setCellValue('D5', $this->summary['total_pengurangan']);

                $sheet->mergeCells('H4:K4');
                $sheet->mergeCells('H5:K5');
                $sheet->setCellValue('H4', 'SALDO TERSEDIA');
                $sheet->setCellValue('H5', $this->summary['saldo_tersedia']);

                $sheet->getRowDimension(4)->setRowHeight(18);
                $sheet->getRowDimension(5)->setRowHeight(24);

                $kpiBlocks = [
                    ['range' => 'A4:C5', 'label' => 'A4:C4', 'val' => 'A5:C5', 'bg' => 'EFF6FF', 'color' => '1D4ED8'],
                    ['range' => 'D4:G5', 'label' => 'D4:G4', 'val' => 'D5:G5', 'bg' => 'FEF2F2', 'color' => 'DC2626'],
                    ['range' => 'H4:K5', 'label' => 'H4:K4', 'val' => 'H5:K5', 'bg' => 'ECFDF5', 'color' => '059669'],
                ];

                foreach ($kpiBlocks as $block) {
                    $sheet->getStyle($block['range'])->applyFromArray([
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => $block['bg']],
                        ],
                        'borders' => [
                            'outline' => [
                                'borderStyle' => Border::BORDER_THIN,
                                'color' => ['rgb' => 'CBD5E1'],
                            ],
                        ],
                    ]);
                    $sheet->getStyle($block['label'])->applyFromArray([
                        'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '475569']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_BOTTOM],
                    ]);
                    $sheet->getStyle($block['val'])->applyFromArray([
                        'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => $block['color']]],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                    $sheet->getStyle($block['val'])->getNumberFormat()->setFormatCode('"Rp "#,##0');
                }

                $sheet->getRowDimension(6)->setRowHeight(8);

                // 4. Header Tabel (Row 7)
                $sheet->getRowDimension(7)->setRowHeight(24);
                $sheet->getStyle('A7:K7')->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'size' => 10,
                        'color' => ['rgb' => 'FFFFFF'],
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '2563EB'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '1D4ED8'],
                        ],
                    ],
                ]);

                // 5. Styling Data Rows & Baris Total
                if ($this->rowNumber > 0) {
                    $firstDataRow = 8;
                    $lastDataRow = 7 + $this->rowNumber;

                    $sheet->getStyle("A{$firstDataRow}:K{$lastDataRow}")->applyFromArray([
                        'font' => ['size' => 10, 'color' => ['rgb' => '1E293B']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => Border::BORDER_THIN,
                                'color' => ['rgb' => 'E2E8F0'],
                            ],
                        ],
                    ]);

                    $sheet->getStyle("A{$firstDataRow}:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("B{$firstDataRow}:B{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("C{$firstDataRow}:C{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("E{$firstDataRow}:E{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("G{$firstDataRow}:G{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("G{$firstDataRow}:G{$lastDataRow}")->getFont()->setBold(true);
                    $sheet->getStyle("H{$firstDataRow}:H{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("I{$firstDataRow}:J{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("K{$firstDataRow}:K{$lastDataRow}")->getAlignment()->setWrapText(true);

                    // Baris Total
                    $totalRow = $lastDataRow + 1;
                    $sheet->mergeCells("A{$totalRow}:F{$totalRow}");
                    $sheet->setCellValue("A{$totalRow}", "TOTAL ({$this->rowNumber} Transaksi)");
                    $sheet->setCellValue("G{$totalRow}", "=SUM(G{$firstDataRow}:G{$lastDataRow})");
                    $sheet->mergeCells("H{$totalRow}:K{$totalRow}");
                    $sheet->getRowDimension($totalRow)->setRowHeight(24);

                    $sheet->getStyle("A{$totalRow}:K{$totalRow}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'E2E8F0'],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '64748B']],
                            'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '64748B']],
                            'left' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                            'right' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                        ],
                    ]);
                    $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("G{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("G{$totalRow}")->getNumberFormat()->setFormatCode('[Color10]+#,##0;[Red]-#,##0;0');

                    $sheet->setAutoFilter("A7:K{$lastDataRow}");
                } else {
                    $sheet->mergeCells('A8:K8');
                    $sheet->setCellValue('A8', 'Tidak ada data transaksi saldo pada periode/filter yang dipilih.');
                    $sheet->getRowDimension(8)->setRowHeight(24);
                    $sheet->getStyle('A8:K8')->applyFromArray([
                        'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '64748B']],
                        'alignment' => [
                            'horizontal' => Alignment::HORIZONTAL_CENTER,
                            'vertical' => Alignment::VERTICAL_CENTER,
                        ],
                        'borders' => [
                            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                        ],
                    ]);
                }

                // Freeze header tabel agar tetap terlihat saat scroll
                $sheet->freezePane('A8');
            },
        ];
    }
}
