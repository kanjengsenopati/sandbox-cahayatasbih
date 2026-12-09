<?php

namespace Tests\Unit;

use App\Exports\ReportTransactionExport;
use App\Models\Bill;
use App\Models\BillType;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Tests\TestCase;

class ReportTransactionExportTest extends TestCase
{
    private function makeExport(): ReportTransactionExport
    {
        return new class extends ReportTransactionExport {
            protected function getScopedContext(): array
            {
                return [null, ['school-1'], collect(), null, []];
            }
        };
    }

    private function makeTransaction(string $type, int $payAmount, array $details = []): Transaction
    {
        $tx = new Transaction();
        $tx->type = $type;
        $tx->pay_amount = $payAmount;
        $tx->created_at = '2026-12-09 09:40:00';
        $tx->setRelation('student', null);
        $tx->setRelation('paymentMethod', null);
        $tx->setRelation('admin', null);
        $tx->setRelation('transactionDetails', new Collection($details));

        return $tx;
    }

    private function makeBillDetail(
        string $billTypeName,
        string $billTypeKind,
        ?int $month,
        ?int $year,
        int $amount
    ): TransactionDetail {
        $billType = new BillType();
        $billType->name = $billTypeName;
        $billType->type = $billTypeKind;

        $bill = new Bill();
        $bill->month = $month;
        $bill->year = $year;
        $bill->amount = $amount;
        $bill->setRelation('billType', $billType);

        $detail = new TransactionDetail();
        $detail->amount = $amount;
        $detail->setRelation('bill', $bill);

        return $detail;
    }

    public function test_single_monthly_bill_appends_period_month_and_returns_numeric_currency_cells(): void
    {
        $export = $this->makeExport();
        $tx = $this->makeTransaction(Transaction::TYPE_BILL, 600000, [
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 12, 2026, 600000),
        ]);

        $row = $export->map([$tx]);

        $this->assertSame('SYAHRIAH MA (Desember 2026)', $row[6]);
        $this->assertSame(600000, $row[7]);
        $this->assertSame(600000, $row[15]); // Desember
        $this->assertSame(0, $row[16]); // Januari
        $this->assertSame(0, $row[17]); // Februari
    }

    public function test_multiple_monthly_bills_are_grouped_and_sorted_chronologically(): void
    {
        $export = $this->makeExport();
        $tx = $this->makeTransaction(Transaction::TYPE_BILL, 200000, [
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 2, 2027, 100000),
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 1, 2027, 100000),
        ]);

        $row = $export->map([$tx]);

        $this->assertSame('SYAHRIAH MA (Januari 2027, Februari 2027)', $row[6]);
        $this->assertSame(200000, $row[7]);
        $this->assertSame(100000, $row[16]); // Januari
        $this->assertSame(100000, $row[17]); // Februari
    }

    public function test_cross_year_monthly_bills_are_sorted_by_year_then_month(): void
    {
        $export = $this->makeExport();
        $tx = $this->makeTransaction(Transaction::TYPE_BILL, 200000, [
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 1, 2027, 100000),
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 12, 2026, 100000),
        ]);

        $row = $export->map([$tx]);

        $this->assertSame('SYAHRIAH MA (Desember 2026, Januari 2027)', $row[6]);
    }

    public function test_mixed_other_and_monthly_bills_only_append_period_to_monthly_bill(): void
    {
        $export = $this->makeExport();
        $tx = $this->makeTransaction(Transaction::TYPE_BILL, 2470000, [
            $this->makeBillDetail('BIAYA APLIKASI CT - MA', BillType::TYPE_OTHER, 12, 2026, 1970000),
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 12, 2026, 500000),
        ]);

        $row = $export->map([$tx]);

        $this->assertSame('BIAYA APLIKASI CT - MA, SYAHRIAH MA (Desember 2026)', $row[6]);
        $this->assertSame(2470000, $row[7]);
    }

    public function test_monthly_bill_without_year_or_month_falls_back_gracefully(): void
    {
        $export = $this->makeExport();

        $txNoYear = $this->makeTransaction(Transaction::TYPE_BILL, 100000, [
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 1, null, 100000),
        ]);
        $this->assertSame('SYAHRIAH MA (Januari)', $export->map([$txNoYear])[6]);

        $txNoMonth = $this->makeTransaction(Transaction::TYPE_BILL, 100000, [
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, null, 2027, 100000),
        ]);
        $this->assertSame('SYAHRIAH MA', $export->map([$txNoMonth])[6]);
    }

    public function test_saldo_and_saving_transactions_remain_unchanged(): void
    {
        $export = $this->makeExport();

        $saldoTx = $this->makeTransaction(Transaction::TYPE_SALDO, 50487);
        $saldoRow = $export->map([$saldoTx]);
        $this->assertSame('Saldo', $saldoRow[6]);
        $this->assertSame(50487, $saldoRow[7]);

        $savingTx = $this->makeTransaction(Transaction::TYPE_SAVING, 75000);
        $savingRow = $export->map([$savingTx]);
        $this->assertSame('Tabungan', $savingRow[6]);
        $this->assertSame(75000, $savingRow[7]);
    }

    public function test_accounting_format_and_alignment_are_applied_to_nominal_and_monthly_columns(): void
    {
        $export = $this->makeExport();
        $formats = $export->columnFormats();

        $expectedColumns = ['H', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V'];
        foreach ($expectedColumns as $col) {
            $this->assertArrayHasKey($col, $formats);
            $this->assertSame(ReportTransactionExport::ACCOUNTING_IDR_FORMAT, $formats[$col]);
        }

        request()->merge(['start_date' => '2026-12-01']);
        $tx = $this->makeTransaction(Transaction::TYPE_BILL, 200000, [
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 1, 2027, 100000),
            $this->makeBillDetail('SYAHRIAH MA', BillType::TYPE_MONTHLY, 2, 2027, 100000),
        ]);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($export->headings(), null, 'A1', true);
        $sheet->fromArray($export->map([$tx]), null, 'A2', true);

        $export->styles($sheet);

        $this->assertSame(Alignment::HORIZONTAL_GENERAL, $sheet->getStyle('H2')->getAlignment()->getHorizontal());
        $this->assertSame(Alignment::HORIZONTAL_GENERAL, $sheet->getStyle('K2')->getAlignment()->getHorizontal());
        $this->assertSame(Alignment::HORIZONTAL_GENERAL, $sheet->getStyle('V2')->getAlignment()->getHorizontal());
    }
}
