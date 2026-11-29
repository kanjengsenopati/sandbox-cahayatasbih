<?php

namespace App\Http\Controllers\Admin;

use Carbon\Carbon;
use App\Models\School;
use App\Models\Classroom;
use App\Models\AcademicYear;
use App\Models\SaldoHistory;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Yajra\DataTables\DataTables;
use App\Exports\SaldoStudentExport;
use App\Exports\SaldoStudentCsvExport;
use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

class ReportSaldoController extends Controller
{

    public function index()
    {
        if (!Auth::user()->can('Manage Laporan Saldo Santri')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }

        if (request()->ajax()) {
            return $this->handleAjaxRequest();
        }

        $outlets = Outlet::orderBy('name', 'asc')->get();
        $schools = School::orderBy('name', 'asc')->get();
        $classrooms = Classroom::orderBy('name', 'asc')->get();
        return view('admins.report-saldo.index', compact('outlets', 'schools', 'classrooms'));
    }

    protected function handleAjaxRequest()
    {
        $data = $this->querySaldoHistory();

        if (request()->type == 'total') {
            return $this->calculateTotals($data);
        } elseif (request()->type == 'table') {
            return $this->formatDataTable($data);
        }

        return response()->json(['error' => 'Invalid request type'], 400);
    }

    public static function buildSaldoHistoryQuery(Request $request)
    {
        return SaldoHistory::with(['student.classroom.school', 'outlet'])
            ->where('status', SaldoHistory::STATUS_SUCCESS)
            ->when($request->filled('outlet_id'), function ($query) use ($request) {
                $query->where('outlet_id', $request->outlet_id);
            })
            ->when($request->filled('school_id'), function ($query) use ($request) {
                // Use JOIN-based filtering instead of nested whereHas for better performance
                $studentIds = Student::join('classrooms', 'students.classroom_id', '=', 'classrooms.id')
                    ->where('classrooms.school_id', $request->school_id)
                    ->pluck('students.id');
                $query->whereIn('student_id', $studentIds);
            })
            ->when($request->filled('classroom_id'), function ($query) use ($request) {
                $query->whereIn('student_id',
                    Student::where('classroom_id', $request->classroom_id)->pluck('id')
                );
            })
            ->when($request->filled('start_date'), function ($query) use ($request) {
                $query->whereDate('created_at', '>=', $request->start_date);
            })
            ->when($request->filled('end_date'), function ($query) use ($request) {
                $query->whereDate('created_at', '<=', $request->end_date);
            });
    }

    public static function computeAvailableBalance(Request $request): float
    {
        return (float) Student::when($request->filled('school_id'), function ($q) use ($request) {
                $q->whereHas('classroom', function ($c) use ($request) {
                    $c->where('school_id', $request->school_id);
                });
            })
            ->when($request->filled('classroom_id'), function ($q) use ($request) {
                $q->where('classroom_id', $request->classroom_id);
            })
            ->sum('saldo');
    }

    public static function computeSummaryTotals(Request $request, $baseQuery = null): array
    {
        $query = $baseQuery ? (clone $baseQuery) : self::buildSaldoHistoryQuery($request);

        $totals = $query->selectRaw("
            SUM(CASE WHEN type = ? AND status = ? THEN amount ELSE 0 END) as total_topup,
            SUM(CASE WHEN type IN (?, ?) AND status = ? THEN amount ELSE 0 END) as total_pengurangan
        ", [
            SaldoHistory::TYPE_IN, SaldoHistory::STATUS_SUCCESS,
            SaldoHistory::TYPE_OUT, SaldoHistory::TYPE_WITHDRAW, SaldoHistory::STATUS_SUCCESS
        ])->first();

        return [
            'total_topup' => (float) ($totals->total_topup ?? 0),
            'total_pengurangan' => (float) ($totals->total_pengurangan ?? 0),
            'saldo_tersedia' => self::computeAvailableBalance($request),
        ];
    }

    protected function querySaldoHistory()
    {
        return self::buildSaldoHistoryQuery(request());
    }

    protected function calculateTotals($data)
    {
        $summary = self::computeSummaryTotals(request(), $data);

        return response()->json([
            'total_topup' => number_format($summary['total_topup'], 0, ',', '.'),
            'total_pengurangan' => number_format($summary['total_pengurangan'], 0, ',', '.'),
            'saldo_tersedia' => number_format($summary['saldo_tersedia'], 0, ',', '.'),
        ]);
    }

    protected function calculateAvailableBalance()
    {
        return self::computeAvailableBalance(request());
    }

    protected function formatDataTable($data)
    {
        session()->save();

        return DataTables::of($data)
            ->filterColumn('student.name', function ($query, $keyword) {
                $query->whereHas('student', function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%")
                      ->orWhere('nis', 'like', "%{$keyword}%")
                      ->orWhere('nisn', 'like', "%{$keyword}%");
                });
            })
            ->filterColumn('student.nis', function ($query, $keyword) {
                $query->whereHas('student', function ($q) use ($keyword) {
                    $q->where('nis', 'like', "%{$keyword}%")
                      ->orWhere('nisn', 'like', "%{$keyword}%")
                      ->orWhere('name', 'like', "%{$keyword}%");
                });
            })
            ->editColumn('amount', function ($data) {
                return $this->formatAmountColumn($data);
            })
            ->editColumn('status', function ($data) {
                return $this->formatStatusColumn($data);
            })
            ->addColumn('date', function ($data) {
                return '<span data-order="' . $data->created_at->timestamp . '">' 
                    . $data->created_at->translatedFormat('d F Y' . ' <br>' . 'H:i:s') 
                    . '</span>';
            })
            ->orderColumn('date', function ($query, $order) {
                $query->orderBy('created_at', $order);
            })
            ->editColumn('balance_before', function ($data) {
                $val = (float) ($data->balance_before ?? 0);
                return '<span data-order="' . $val . '">' . \format_saldo_badge($data->balance_before) . '</span>';
            })
            ->orderColumn('balance_before', function ($query, $order) {
                $query->orderBy('balance_before', $order);
            })
            ->editColumn('balance_after', function ($data) {
                $val = (float) ($data->balance_after ?? 0);
                return '<span data-order="' . $val . '">' . \format_saldo_badge($data->balance_after) . '</span>';
            })
            ->orderColumn('balance_after', function ($query, $order) {
                $query->orderBy('balance_after', $order);
            })
            ->addColumn('action', function ($data) {
                $actionDelete = route('report-saldo.destroy', $data->id);
                return "<div class='d-flex gap-2 flex-nowrap justify-content-center'>" .
                    // add icon delete
                    view('components.action.delete', ['action' => $actionDelete, 'id' => $data->id, 'name' => 'Laporan Saldo Santri']) .
                    "</div>";
            })
            ->rawColumns(['amount', 'status', 'date', 'action', 'balance_before', 'balance_after'])
            ->make(true);
    }

    protected function formatAmountColumn($data)
    {
        $badgeClass = $data->type === 'IN' ? 'bg-success' : 'bg-danger';
        $sign = $data->type === 'IN' ? '+' : '-';
        return "<span class=\"badge {$badgeClass}\">{$sign}" . number_format($data->amount, 0, ',', '.') . "</span>";
    }

    protected function formatStatusColumn($data)
    {
        $badgeClass = $data->status === SaldoHistory::STATUS_SUCCESS ? 'bg-success' : ($data->status === SaldoHistory::STATUS_PENDING ? 'bg-warning' : 'bg-danger');
        return "<span class=\"badge {$badgeClass}\">{$data->status}</span>";
    }


    public function export(Request $request)
    {
        if (!Auth::user()->can('Manage Laporan Saldo Santri')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Maaf, Anda tidak memiliki akses untuk export laporan saldo santri',
                ], 403);
            }
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }

        session()->save();
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        try {
            $requestedType = strtolower((string) $request->input('type', 'xlsx'));
            $ext = in_array($requestedType, ['xlsx', 'csv'], true) ? $requestedType : 'xlsx';
            $fileName = $this->buildExportFilename($request, $ext);

            if ($ext === 'csv') {
                return Excel::download(
                    new SaldoStudentCsvExport($request),
                    $fileName,
                    ExcelWriter::CSV
                );
            }

            return Excel::download(
                new SaldoStudentExport($request),
                $fileName,
                ExcelWriter::XLSX
            );
        } catch (\Throwable $e) {
            Log::error('Gagal export laporan saldo santri: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyiapkan file export: ' . $e->getMessage(),
                ], 500);
            }

            return redirect()->back()->with('error', 'Gagal menyiapkan file export: ' . $e->getMessage());
        }
    }

    protected function buildExportFilename(Request $request, string $ext): string
    {
        $parts = ['laporan_saldo_santri'];

        if ($request->filled('school_id')) {
            $schoolName = School::where('id', $request->school_id)->value('name');
            if ($schoolName) {
                $parts[] = Str::slug($schoolName, '-');
            }
        }

        if ($request->filled('classroom_id')) {
            $classroomName = Classroom::where('id', $request->classroom_id)->value('name');
            if ($classroomName) {
                $parts[] = 'kelas-' . Str::slug($classroomName, '-');
            }
        }

        if ($request->filled('outlet_id')) {
            $outletName = Outlet::where('id', $request->outlet_id)->value('name');
            if ($outletName) {
                $parts[] = Str::slug($outletName, '-');
            }
        }

        $formatDatePart = function (?string $date): ?string {
            if (!$date || strtolower($date) === 'all') {
                return null;
            }
            try {
                return Carbon::parse($date)->locale('id')->translatedFormat('d-M-Y');
            } catch (\Throwable $e) {
                return preg_replace('/[^A-Za-z0-9\-]/', '-', $date);
            }
        };

        $startFormatted = $formatDatePart($request->input('start_date'));
        $endFormatted = $formatDatePart($request->input('end_date'));

        if ($startFormatted && $endFormatted) {
            $parts[] = ($startFormatted === $endFormatted)
                ? $startFormatted
                : "{$startFormatted}_sd_{$endFormatted}";
        } elseif ($startFormatted) {
            $parts[] = "mulai_{$startFormatted}";
        } elseif ($endFormatted) {
            $parts[] = "sd_{$endFormatted}";
        } else {
            $parts[] = 'semua_periode';
        }

        return implode('_', $parts) . '.' . $ext;
    }

    public function destroy($id)
    {

        if (!Auth::user()->can('Delete Laporan Saldo Santri')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        $saldoHistory = SaldoHistory::findOrFail($id);

        $saldoHistory->delete();
        return redirect()->back()->with('success', 'Data Riwayat Saldo Santri berhasil dihapus');
    }
}
