<?php

namespace App\Exports;

use Carbon\Carbon;
use App\Models\BillType;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Illuminate\Support\Facades\DB;
use App\Traits\CanonicalBillTypeTrait;
use Generator;

class ReportTransactionExport implements FromGenerator, WithHeadings, WithColumnWidths, WithMapping, WithColumnFormatting, WithTitle, WithCustomStartCell, WithStyles
{
    use CanonicalBillTypeTrait;

    /**
     * Format Accounting Excel: simbol Rp rata kiri, nominal rata kanan, nilai 0 tampil sebagai "Rp   0".
     */
    public const ACCOUNTING_IDR_FORMAT = '_("Rp"* #,##0_);_("Rp"* (#,##0);_("Rp"* "0"_);_(@_)';

    private $rowNumber = 0;
    private ?array $memoizedScopedSchoolIds = null;
    private ?\Illuminate\Support\Collection $memoizedAllowedBillItemIds = null;
    private ?array $memoizedMatchingInfo = null;

    protected function getScopedContext(): array
    {
        $requestedSchoolId = (request()->filled('school_id') && request()->school_id !== 'null')
            ? request()->school_id
            : null;

        if ($this->memoizedScopedSchoolIds === null) {
            $this->memoizedScopedSchoolIds = $this->resolveScopedSchoolIds($requestedSchoolId);
        }

        if ($this->memoizedAllowedBillItemIds === null) {
            $this->memoizedAllowedBillItemIds = $this->getBillItemIdsBySchoolIds($this->memoizedScopedSchoolIds);
        }

        $filterTagihan = request()->filled('bill_type_id') ? request()->input('bill_type_id') : null;
        if ($this->memoizedMatchingInfo === null) {
            $this->memoizedMatchingInfo = $filterTagihan
                ? $this->getMatchingBillTypeInfo($filterTagihan, $this->memoizedAllowedBillItemIds)
                : ['ids' => [], 'names' => []];
        }

        return [
            $requestedSchoolId,
            $this->memoizedScopedSchoolIds,
            $this->memoizedAllowedBillItemIds,
            $filterTagihan,
            $this->memoizedMatchingInfo['ids'],
        ];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function baseQuery()
    {
        [$requestedSchoolId, $scopedSchoolIds, $allowedBillItemIds, $filterTagihan, $matchedIds] = $this->getScopedContext();

        $txTypeFilter = request()->input('type_data');
        if (!in_array($txTypeFilter, [Transaction::TYPE_BILL, Transaction::TYPE_SALDO, Transaction::TYPE_SAVING], true)) {
            $reqType = request()->input('type');
            if (in_array($reqType, [Transaction::TYPE_BILL, Transaction::TYPE_SALDO, Transaction::TYPE_SAVING], true)) {
                $txTypeFilter = $reqType;
            } else {
                $txTypeFilter = null;
            }
        }

        return Transaction::where('status', Transaction::STATUS_PAID)
            ->with('student', 'student.classroom.school', 'paymentMethod', 'admin', 'transactionDetails.bill.billType')
            ->when(empty($scopedSchoolIds), function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when(request()->filled('start_date'), function ($query) {
                $query->whereDate('created_at', '>=', request()->start_date);
            })
            ->when(request()->filled('end_date'), function ($query) {
                $query->whereDate('created_at', '<=', request()->end_date);
            })
            ->when(request()->filled('admin_id'), function ($query) {
                $query->where('admin_id', request()->admin_id);
            })
            ->when(request()->filled('student_name'), function ($query) {
                $searchName = strtolower(trim(request()->student_name));
                $query->whereHas('student', function ($sQ) use ($searchName) {
                    $sQ->whereRaw('LOWER(name) LIKE ?', ['%' . $searchName . '%'])
                       ->orWhereRaw('LOWER(nis) LIKE ?', ['%' . $searchName . '%'])
                       ->orWhereRaw('LOWER(nisn) LIKE ?', ['%' . $searchName . '%']);
                });
            })
            ->schoolFilter('school_id', $requestedSchoolId)
            ->classroomFilter('classroom_id', request()->classroom_id)
            ->filter('type', $txTypeFilter)
            ->where(function ($uptQuery) use ($allowedBillItemIds) {
                $uptQuery->where('type', '!=', Transaction::TYPE_BILL)
                    ->orWhere(function ($billTxQuery) use ($allowedBillItemIds) {
                        if ($allowedBillItemIds->isEmpty()) {
                            $billTxQuery->whereRaw('1 = 0');
                        } else {
                            $billTxQuery->whereExists(function ($sub) use ($allowedBillItemIds) {
                                $sub->select(DB::raw(1))
                                    ->from('transaction_details')
                                    ->join('bills', 'transaction_details.bill_id', '=', 'bills.id')
                                    ->join('bill_types', 'bills.bill_type_id', '=', 'bill_types.id')
                                    ->whereColumn('transaction_details.transaction_id', 'transactions.id')
                                    ->whereNull('transaction_details.deleted_at')
                                    ->whereNull('bills.deleted_at')
                                    ->whereIn('bill_types.bill_item_id', $allowedBillItemIds);
                            });
                        }
                    });
            })
            ->when(!empty($filterTagihan), function ($query) use ($matchedIds, $allowedBillItemIds) {
                $query->where('type', \App\Models\Transaction::TYPE_BILL);

                if (empty($matchedIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereExists(function ($subQuery) use ($matchedIds, $allowedBillItemIds) {
                        $subQuery->select(DB::raw(1))
                            ->from('transaction_details')
                            ->join('bills', 'transaction_details.bill_id', '=', 'bills.id')
                            ->join('bill_types', 'bills.bill_type_id', '=', 'bill_types.id')
                            ->whereColumn('transaction_details.transaction_id', 'transactions.id')
                            ->whereNull('transaction_details.deleted_at')
                            ->whereNull('bills.deleted_at')
                            ->whereIn('bill_types.id', $matchedIds);

                        if ($allowedBillItemIds->isNotEmpty()) {
                            $subQuery->whereIn('bill_types.bill_item_id', $allowedBillItemIds);
                        }
                    });
                }
            })
            ->hasSchool()
            ->orderBy('student_id')
            ->orderBy(DB::raw('DATE(created_at)'))
            ->orderBy('created_at'); // memastikan urutan di dalam hari yang sama
    }

    public function generator(): Generator
    {
        $query = $this->baseQuery();
        $currentGroup = [];
        $currentKey = null;

        $page = 1;
        $perPage = 300;

        while (true) {
            $transactions = (clone $query)->forPage($page, $perPage)->get();
            if ($transactions->isEmpty()) {
                break;
            }

            foreach ($transactions as $transaction) {
                $createdDate = $transaction->created_at ? Carbon::parse($transaction->created_at)->format('Y-m-d') : '';
                $key = $transaction->student_id . '_' . $createdDate . '_' . $transaction->type;
                
                if ($currentKey !== $key) {
                    if (!empty($currentGroup)) {
                        yield $currentGroup;
                    }
                    $currentGroup = [$transaction];
                    $currentKey = $key;
                } else {
                    $currentGroup[] = $transaction;
                }
            }

            $page++;
            unset($transactions);
        }

        if (!empty($currentGroup)) {
            yield $currentGroup;
        }
    }

    public function map($transactions): array
    {
        $this->rowNumber++;
        [, , $allowedBillItemIds, $filterTagihan, $matchedIds] = $this->getScopedContext();
        $allowedBillItemIdsArray = $allowedBillItemIds->all();

        // Gunakan transaksi pertama untuk data siswa, dll
        $firstTx = $transactions[0];
        // Gunakan transaksi terakhir untuk tanggal/petugas karena dia yang terbaru di hari itu
        $lastTx = end($transactions);

        $allDetails = collect();
        $totalNominal = 0;

        foreach ($transactions as $tx) {
            $details = $tx->transactionDetails ?? collect();
            if ($tx->type === Transaction::TYPE_BILL) {
                $details = $details->filter(function ($detail) use ($allowedBillItemIdsArray, $filterTagihan, $matchedIds) {
                    $bt = $detail->bill?->billType;
                    if (!$bt) {
                        return false;
                    }
                    if (!empty($allowedBillItemIdsArray) && !in_array($bt->bill_item_id, $allowedBillItemIdsArray, true)) {
                        return false;
                    }
                    if (!empty($filterTagihan)) {
                        return in_array($bt->id, $matchedIds, true);
                    }
                    return true;
                });
            }

            if ($tx->type === Transaction::TYPE_BILL) {
                if (!empty($filterTagihan)) {
                    foreach ($details as $detail) {
                        $amt = $detail->amount ?: ($detail->bill?->amount ?? 0);
                        $totalNominal += (int) $amt;
                    }
                } else {
                    $totalNominal += $tx->pay_amount;
                }
            } else {
                $totalNominal += $tx->pay_amount;
            }

            $allDetails = $allDetails->merge($details);
        }

        // Tentukan teks kolom Item Tagihan (sertakan periode bulan untuk tagihan bulanan)
        $itemTagihan = '-';
        if ($firstTx->type === Transaction::TYPE_BILL) {
            $itemTagihan = $this->formatItemTagihan($allDetails, $filterTagihan ?: '-');
        } elseif ($firstTx->type === Transaction::TYPE_SALDO) {
            $itemTagihan = 'Saldo';
        } elseif ($firstTx->type === Transaction::TYPE_SAVING) {
            $itemTagihan = 'Tabungan';
        }

        $baseRow = [
            $this->rowNumber,
            Carbon::parse($lastTx->created_at)->translatedFormat('l, d F Y H:i:s'),
            $firstTx->student?->name ?? '-',
            $firstTx->student?->classroom?->name ?? '-',
            $firstTx->student?->classroom?->school?->name ?? '-',
            $this->getTransactionTypeBadge($firstTx->type),
            $itemTagihan,
            (int) $totalNominal,
            $lastTx->paymentMethod?->name ?? '-',
            $lastTx->admin?->name ?? '-',
        ];

        $monthlyColumns = $this->getMonthlyBreakdown($transactions, $filterTagihan, $matchedIds, $allowedBillItemIdsArray);

        return array_merge($baseRow, $monthlyColumns);
    }

    /**
     * Format teks kolom Item Tagihan dengan menyertakan periode bulan untuk tagihan bulanan (MONTHLY).
     * Contoh:
     * - SYAHRIAH MA (Januari 2027)
     * - SYAHRIAH MA (Januari 2027, Februari 2027)
     * - BIAYA APLIKASI CT - MA, SYAHRIAH MA (Januari 2027)
     */
    private function formatItemTagihan($details, string $fallback = '-'): string
    {
        $grouped = [];

        foreach ($details as $detail) {
            $bill = $detail->bill;
            $billType = $bill?->billType;
            $name = $billType?->name;

            if (empty($name)) {
                continue;
            }

            if (!isset($grouped[$name])) {
                $grouped[$name] = [];
            }

            if ($billType->type === BillType::TYPE_MONTHLY && !empty($bill?->month)) {
                $monthNum = (int) $bill->month;
                $monthName = $bill->translated_month;

                if (!empty($monthName)) {
                    $yearNum = (int) ($bill->year ?? 0);
                    $label = $yearNum > 0 ? "{$monthName} {$yearNum}" : $monthName;
                    $sortKey = sprintf('%04d-%02d', $yearNum, $monthNum);
                    $grouped[$name][$sortKey] = $label;
                }
            }
        }

        if (empty($grouped)) {
            return $fallback;
        }

        $parts = [];
        foreach ($grouped as $name => $periods) {
            if (!empty($periods)) {
                ksort($periods);
                $parts[] = $name . ' (' . implode(', ', array_values($periods)) . ')';
            } else {
                $parts[] = $name;
            }
        }

        return implode(', ', $parts);
    }

    private function getTransactionTypeBadge($type): string
    {
        return match ($type) {
            Transaction::TYPE_BILL => 'Tagihan',
            Transaction::TYPE_SALDO => 'Saldo',
            Transaction::TYPE_SAVING => 'Tabungan',
            default => '-',
        };
    }

    /**
     * Breakdown nominal pembayaran ke 12 kolom bulan (Juli s/d Juni).
     */
    private function getMonthlyBreakdown($transactions, $filterTagihan, $matchedIds, array $allowedBillItemIdsArray = []): array
    {
        $monthMap = [
            7  => 0, // Juli
            8  => 1, // Agustus
            9  => 2, // September
            10 => 3, // Oktober
            11 => 4, // November
            12 => 5, // Desember
            1  => 6, // Januari
            2  => 7, // Februari
            3  => 8, // Maret
            4  => 9, // April
            5  => 10, // Mei
            6  => 11, // Juni
        ];

        $monthlyTotals = array_fill(0, 12, 0);

        foreach ($transactions as $tx) {
            if ($tx->type === Transaction::TYPE_BILL) {
                $details = $tx->transactionDetails ?? collect();
                
                // Terapkan filter UPT & Jenis Tagihan yang ketat
                $details = $details->filter(function ($detail) use ($allowedBillItemIdsArray, $filterTagihan, $matchedIds) {
                    $bt = $detail->bill?->billType;
                    if (!$bt) {
                        return false;
                    }
                    if (!empty($allowedBillItemIdsArray) && !in_array($bt->bill_item_id, $allowedBillItemIdsArray, true)) {
                        return false;
                    }
                    if (!empty($filterTagihan)) {
                        return in_array($bt->id, $matchedIds, true);
                    }
                    return true;
                });

                $detailCount = $details->count();
                if ($detailCount > 0) {
                    foreach ($details as $detail) {
                        $bill = $detail->bill;
                        $m = (int) ($bill?->month ?? 0);

                        $amount = 0;
                        if (!empty($detail->amount) && (int)$detail->amount > 0) {
                            $amount = (int) $detail->amount;
                        } elseif ($bill && !empty($bill->amount) && (int)$bill->amount > 0) {
                            $amount = (int) $bill->amount;
                        } elseif ($detailCount > 0 && !empty($tx->pay_amount)) {
                            // Only fallback to pay_amount average if no specific item amount is found
                            $amount = (int) round($tx->pay_amount / $detailCount);
                        }

                        if (isset($monthMap[$m])) {
                            $idx = $monthMap[$m];
                            $monthlyTotals[$idx] += $amount;
                        }
                    }
                }
            }
        }

        return array_map(function ($amount) {
            return (int) $amount;
        }, $monthlyTotals);
    }

    protected function getAcademicYearYears(): array
    {
        if (request()->filled('end_date')) {
            $date = Carbon::parse(request()->end_date);
            $month = (int) $date->format('n');
            $year = (int) $date->format('Y');
            $startYear = $month >= 7 ? $year : $year - 1;
            $endYear = $startYear + 1;
            return [$startYear, $endYear];
        } elseif (request()->filled('start_date')) {
            $date = Carbon::parse(request()->start_date);
            $month = (int) $date->format('n');
            $year = (int) $date->format('Y');
            $startYear = $month >= 7 ? $year : $year - 1;
            $endYear = $startYear + 1;
            return [$startYear, $endYear];
        }

        $activeAy = \App\Models\AcademicYear::where('is_active', 1)->first();
        if ($activeAy) {
            $startYear = $activeAy->getStartYearSafe() ?? (int) ($activeAy->start_year ?? date('Y'));
            $endYear = (int) ($activeAy->end_year ?? ($startYear + 1));
            return [$startYear, $endYear];
        }

        $currentMonth = (int) date('n');
        $currentYear = (int) date('Y');
        $startYear = $currentMonth >= 7 ? $currentYear : $currentYear - 1;
        $endYear = $startYear + 1;
        return [$startYear, $endYear];
    }

    public function headings(): array
    {
        [$startYear, $endYear] = $this->getAcademicYearYears();

        return [
            'No',
            'Tanggal',
            'Nama',
            'Kelas',
            'UPT',
            'Jenis Transaksi',
            'Item Tagihan',
            'Nominal',
            'Metode Pembayaran',
            'Petugas',
            "Juli {$startYear}",
            "Agustus {$startYear}",
            "September {$startYear}",
            "Oktober {$startYear}",
            "November {$startYear}",
            "Desember {$startYear}",
            "Januari {$endYear}",
            "Februari {$endYear}",
            "Maret {$endYear}",
            "April {$endYear}",
            "Mei {$endYear}",
            "Juni {$endYear}",
        ];
    }

    public function columnFormats(): array
    {
        return [
            'H' => self::ACCOUNTING_IDR_FORMAT,
            'K' => self::ACCOUNTING_IDR_FORMAT,
            'L' => self::ACCOUNTING_IDR_FORMAT,
            'M' => self::ACCOUNTING_IDR_FORMAT,
            'N' => self::ACCOUNTING_IDR_FORMAT,
            'O' => self::ACCOUNTING_IDR_FORMAT,
            'P' => self::ACCOUNTING_IDR_FORMAT,
            'Q' => self::ACCOUNTING_IDR_FORMAT,
            'R' => self::ACCOUNTING_IDR_FORMAT,
            'S' => self::ACCOUNTING_IDR_FORMAT,
            'T' => self::ACCOUNTING_IDR_FORMAT,
            'U' => self::ACCOUNTING_IDR_FORMAT,
            'V' => self::ACCOUNTING_IDR_FORMAT,
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,   // No
            'B' => 26,  // Tanggal
            'C' => 30,  // Nama
            'D' => 16,  // Kelas
            'E' => 20,  // UPT
            'F' => 16,  // Jenis Transaksi
            'G' => 38,  // Item Tagihan (lega untuk nama tagihan + periode bulan)
            'H' => 18,  // Nominal
            'I' => 18,  // Metode Pembayaran
            'J' => 22,  // Petugas
            'K' => 16,  // Juli
            'L' => 16,  // Agustus
            'M' => 16,  // September
            'N' => 16,  // Oktober
            'O' => 16,  // November
            'P' => 16,  // Desember
            'Q' => 16,  // Januari
            'R' => 16,  // Februari
            'S' => 16,  // Maret
            'T' => 16,  // April
            'U' => 16,  // Mei
            'V' => 16,  // Juni
        ];
    }

    public function title(): string
    {
        return 'Data Transaksi';
    }

    public function startCell(): string
    {
        return 'A1';
    }

    public function styles(Worksheet $sheet)
    {
        $highestCol = $sheet->getHighestColumn();
        $highestRow = $sheet->getHighestRow();

        // 1. Set font default workbook global
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        // 2. Format baris Header A1:{highestCol}1 (Tebal, background biru, teks putih)
        $sheet->getStyle("A1:{$highestCol}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => [
                    'argb' => '2563EB', // Blue-600
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '1D4ED8'],
                ],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->freezePane('A2');

        // 3. Format baris data secara range (bukan looping per-sel individual)
        if ($highestRow > 1) {
            $sheet->getStyle("A2:{$highestCol}{$highestRow}")->applyFromArray([
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'E2E8F0'],
                    ],
                ],
            ]);
            $sheet->getStyle("A2:A{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            // Format Accounting Excel ("Rp" rata kiri, nominal rata kanan) bekerja optimal pada alignment General
            $sheet->getStyle("H2:H{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_GENERAL);
            $sheet->getStyle("K2:V{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_GENERAL);
        }
    }

    private function formatRowCurrencyForTextExport(array $mapped): array
    {
        $currencyColumnIndexes = array_merge([7], range(10, 21));
        foreach ($currencyColumnIndexes as $idx) {
            if (isset($mapped[$idx]) && is_numeric($mapped[$idx])) {
                $mapped[$idx] = 'Rp ' . number_format((int) $mapped[$idx], 0, ',', '.');
            }
        }

        return $mapped;
    }

    public function generateDataArray(): array
    {
        $rows = [];
        $rows[] = $this->headings();

        foreach ($this->generator() as $groupedTransactions) {
            $rows[] = $this->formatRowCurrencyForTextExport($this->map($groupedTransactions));
        }

        return [
            'values' => $rows,
            'count' => $this->rowNumber,
        ];
    }

    public function generateTsv(): array
    {
        $headings = $this->headings();
        
        $tsvLines = [];
        $cleanHeadings = array_map(function ($h) {
            return str_replace(["\t", "\r", "\n"], ' ', (string) $h);
        }, $headings);
        $tsvLines[] = implode("\t", $cleanHeadings);

        foreach ($this->generator() as $groupedTransactions) {
            $mapped = $this->formatRowCurrencyForTextExport($this->map($groupedTransactions));
            $cleanCells = array_map(function ($cell) {
                return str_replace(["\t", "\r", "\n"], ' ', (string) $cell);
            }, $mapped);
            $tsvLines[] = implode("\t", $cleanCells);
        }

        return [
            'tsv' => implode("\r\n", $tsvLines),
            'count' => $this->rowNumber,
        ];
    }
}
