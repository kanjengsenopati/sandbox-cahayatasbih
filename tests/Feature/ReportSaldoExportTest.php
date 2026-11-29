<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Classroom;
use App\Models\Outlet;
use App\Models\SaldoHistory;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportSaldoExportTest extends TestCase
{
    use DatabaseTransactions;

    protected Admin $superAdmin;
    protected Outlet $outletA;
    protected Outlet $outletB;
    protected Student $studentA;
    protected Student $studentB;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 10000;');
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->superAdmin = Admin::whereHas('roles', function ($q) {
            $q->where('name', 'Super Admin');
        })->firstOrFail();

        $outlets = Outlet::orderBy('name')->take(2)->get();
        $this->outletA = $outlets->first();
        $this->outletB = $outlets->count() > 1 ? $outlets->get(1) : $this->outletA;

        $this->studentA = Student::with('classroom.school')
            ->whereNotNull('classroom_id')
            ->firstOrFail();

        $this->studentB = Student::with('classroom.school')
            ->whereNotNull('classroom_id')
            ->where('id', '!=', $this->studentA->id)
            ->first() ?? $this->studentA;
    }

    protected function seedIsolatedSaldoHistories(): array
    {
        $topup = SaldoHistory::create([
            'id' => (string) Str::uuid(),
            'student_id' => $this->studentA->id,
            'outlet_id' => $this->outletA->id,
            'type' => SaldoHistory::TYPE_IN,
            'amount' => 50000,
            'balance_before' => 10000,
            'balance_after' => 60000,
            'status' => SaldoHistory::STATUS_SUCCESS,
            'usage' => SaldoHistory::USAGE_TOPUP,
            'description' => 'Topup Uji Export',
            'created_at' => '2099-01-12 09:15:30',
        ]);

        $purchase = SaldoHistory::create([
            'id' => (string) Str::uuid(),
            'student_id' => $this->studentB->id,
            'outlet_id' => $this->outletB->id,
            'type' => SaldoHistory::TYPE_OUT,
            'amount' => 19000,
            'balance_before' => 23500,
            'balance_after' => 4500,
            'status' => SaldoHistory::STATUS_SUCCESS,
            'usage' => SaldoHistory::USAGE_POS,
            'description' => 'Pembayaran Pembelian Barang Rp. 19.000',
            'created_at' => '2099-01-15 10:44:07',
        ]);

        // Transaksi PENDING tidak boleh ikut ter-export
        $pending = SaldoHistory::create([
            'id' => (string) Str::uuid(),
            'student_id' => $this->studentA->id,
            'outlet_id' => $this->outletA->id,
            'type' => SaldoHistory::TYPE_IN,
            'amount' => 99999,
            'balance_before' => 0,
            'balance_after' => 0,
            'status' => SaldoHistory::STATUS_PENDING,
            'usage' => SaldoHistory::USAGE_TOPUP,
            'description' => 'Pending Harus Diabaikan',
            'created_at' => '2099-01-16 08:00:00',
        ]);

        return [$topup, $purchase, $pending];
    }

    public function test_unauthorized_user_cannot_export_report_saldo(): void
    {
        $unauthAdmin = Admin::create([
            'id' => (string) Str::uuid(),
            'name' => 'Test No Permission Admin',
            'email' => 'no-perm-' . Str::random(8) . '@example.com',
            'password' => bcrypt('password'),
            'avatar' => 'default.png',
            'role_id' => $this->superAdmin->role_id ?? 1,
        ]);

        $response = $this->actingAs($unauthAdmin, 'web')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('report-saldo.export', ['type' => 'xlsx']));

        $response->assertStatus(403);
        $response->assertJson(['success' => false]);
    }

    public function test_excel_export_works_for_all_schools_with_kpi_summary_and_ignores_search(): void
    {
        $this->seedIsolatedSaldoHistories();

        $response = $this->actingAs($this->superAdmin, 'web')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('report-saldo.export', [
                'type' => 'xlsx',
                'start_date' => '2099-01-10',
                'end_date' => '2099-01-20',
                'search' => 'KATA_KUNCI_YANG_HARUS_DIABAIKAN',
            ]));

        $response->assertStatus(200);
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringContainsString('laporan_saldo_santri', $disposition);
        $this->assertStringContainsString('10-Jan-2099_sd_20-Jan-2099.xlsx', $disposition);

        $file = $response->getFile();
        $spreadsheet = IOFactory::load($file->getPathname());
        $sheet = $spreadsheet->getActiveSheet();

        // Judul & KPI
        $this->assertSame('LAPORAN TRANSAKSI SALDO SANTRI', $sheet->getCell('A1')->getValue());
        $this->assertEquals(50000, (float) $sheet->getCell('A5')->getValue());
        $this->assertEquals(19000, (float) $sheet->getCell('D5')->getValue());

        // Header 11 kolom pada baris 7
        $expectedHeadings = [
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
        $actualHeadings = [];
        foreach (range('A', 'K') as $col) {
            $actualHeadings[] = $sheet->getCell($col . '7')->getValue();
        }
        $this->assertSame($expectedHeadings, $actualHeadings);

        // Baris data diurutkan terbaru dulu (2099-01-15 lalu 2099-01-12), PENDING diabaikan
        $this->assertEquals(1, $sheet->getCell('A8')->getValue());
        $this->assertSame('15/01/2099 10:44:07', $sheet->getCell('B8')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C8')->getDataType());
        $this->assertEquals(-19000, (float) $sheet->getCell('G8')->getValue());
        $this->assertEquals(23500, (float) $sheet->getCell('I8')->getValue());
        $this->assertEquals(4500, (float) $sheet->getCell('J8')->getValue());

        $this->assertEquals(2, $sheet->getCell('A9')->getValue());
        $this->assertSame('12/01/2099 09:15:30', $sheet->getCell('B9')->getValue());
        $this->assertEquals(50000, (float) $sheet->getCell('G9')->getValue());

        // Baris Total pada baris 10
        $this->assertSame('TOTAL (2 Transaksi)', $sheet->getCell('A10')->getValue());
        $this->assertSame('=SUM(G8:G9)', $sheet->getCell('G10')->getValue());
    }

    public function test_excel_export_respects_school_classroom_and_outlet_filters(): void
    {
        $this->seedIsolatedSaldoHistories();

        $schoolId = $this->studentA->classroom->school_id;
        $classroomId = $this->studentA->classroom_id;

        $response = $this->actingAs($this->superAdmin, 'web')
            ->get(route('report-saldo.export', [
                'type' => 'xlsx',
                'start_date' => '2099-01-10',
                'end_date' => '2099-01-20',
                'school_id' => $schoolId,
                'classroom_id' => $classroomId,
                'outlet_id' => $this->outletA->id,
            ]));

        $response->assertStatus(200);

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Topup Uji Export', $sheet->getCell('K8')->getValue());
        $this->assertSame('TOTAL (1 Transaksi)', $sheet->getCell('A9')->getValue());
        $this->assertSame('=SUM(G8:G8)', $sheet->getCell('G9')->getValue());
    }

    public function test_csv_export_is_pure_flat_table_with_utf8_bom_and_semicolon_delimiter(): void
    {
        $this->seedIsolatedSaldoHistories();

        $response = $this->actingAs($this->superAdmin, 'web')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('report-saldo.export', [
                'type' => 'csv',
                'start_date' => '2099-01-10',
                'end_date' => '2099-01-20',
            ]));

        $response->assertStatus(200);
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringContainsString('.csv', $disposition);

        $rawContent = file_get_contents($response->getFile()->getPathname());
        $this->assertStringStartsWith("\xEF\xBB\xBF", $rawContent, 'CSV wajib diawali UTF-8 BOM');

        $contentWithoutBom = substr($rawContent, 3);
        $lines = array_values(array_filter(
            preg_split("/\r\n|\n|\r/", trim($contentWithoutBom)),
            fn ($line) => $line !== ''
        ));

        // 1 baris header + 2 baris data (tanpa judul, tanpa KPI, tanpa baris total)
        $this->assertCount(3, $lines);

        $headerCols = str_getcsv($lines[0], ';');
        $this->assertSame([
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
        ], $headerCols);

        $row1Cols = str_getcsv($lines[1], ';');
        $this->assertSame('1', $row1Cols[0]);
        $this->assertSame('15/01/2099 10:44:07', $row1Cols[1]);
        $this->assertSame('-19000', $row1Cols[6]);
        $this->assertSame('23500', $row1Cols[8]);
        $this->assertSame('4500', $row1Cols[9]);

        $row2Cols = str_getcsv($lines[2], ';');
        $this->assertSame('2', $row2Cols[0]);
        $this->assertSame('50000', $row2Cols[6]);
    }
}
