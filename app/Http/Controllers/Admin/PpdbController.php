<?php

namespace App\Http\Controllers\Admin;

use App\Models\AcademicYear;
use App\Models\Ppdb;
use App\Models\School;
use App\Models\PpdbType;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\PpdbRegistration;
use Yajra\DataTables\DataTables;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\Admin\PpdbRequest;

class PpdbController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        if (!Auth::user()->can('Manage PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        if (request()->ajax()) {
            session()->save();
            $data = Ppdb::with('ppdbType', 'academicYear', 'school')->where('is_active', true)->hasSchool()->latest();
            return DataTables::of($data)
                ->editColumn('image', function ($data) {
                    return "<img src='" . asset($data->image) . "' width='100px' />";
                })
                ->addColumn('status', function ($data) {
                    return $data->is_active ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-danger">Tidak Aktif</span>';
                })
                ->addColumn('action', function ($data) {
                    $actionShow = route('ppdb.show', $data->id);
                    $actionEdit = route('ppdb.edit', $data->id);
                    $actionDelete = route('ppdb.destroy', $data->id);
                    return "<div class='d-flex justify-content-center'>" .
                        view('components.action.show', ['action' => $actionShow, 'label' => 'Peserta']) .
                        view('components.action.edit', ['action' => $actionEdit, 'name' => 'PPDB']) .
                        view('components.action.delete', ['action' => $actionDelete, 'id' => $data->id, 'name' => 'PPDB']) .
                        "</div>";
                })
                ->rawColumns(['action', 'image', 'status'])
                ->make(true);
        }
        return view('admins.ppdb.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        if (!Auth::user()->can('Create PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        return view('admins.ppdb.create-edit', [
            'ppdbTypes' => PpdbType::where('is_active', true)->get(),
            'schools' => School::hasSchool()->orderBy('name', 'asc')->get()
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(PpdbRequest $request)
    {
        if (!Auth::user()->can('Create PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        $data = $request->validated();
        if ($request->hasFile('image')) {
            $data['image'] = 'storage/' . $request->file('image')->store('images/ppdb', 'public');
        }
        $data['slug'] = Str::slug($data['name']);
        Ppdb::create($data);
        return redirect()->route('ppdb.index')->with('success', 'Data berhasil ditambahkan');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id)
    {
        if (!Auth::user()->can('Manage PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        $ppdb = Ppdb::with(['school', 'academicYear'])->findOrFail($id);

        if ($request->ajax()) {
            session()->save();
            $query = PpdbRegistration::with(['track.ppdbWave.academicYear', 'track.school', 'user'])
                ->whereHas('track', function ($q) use ($ppdb) {
                    $q->where('school_id', $ppdb->school_id);
                })
                ->latest();

            if ($request->filled('academic_year_id')) {
                $academicYearId = $request->academic_year_id;
                $query->whereHas('track.ppdbWave', function ($q) use ($academicYearId) {
                    $q->where('academic_year_id', $academicYearId);
                });
            }

            return DataTables::of($query)
                ->addColumn('no_reg', function ($row) {
                    return e($row->registration_code ?? '-');
                })
                ->addColumn('student_name', function ($row) {
                    return e($row->name ?? '-');
                })
                ->addColumn('gender', function ($row) {
                    $gender = strtoupper(trim((string) ($row->gender ?? '')));
                    if ($gender === 'L' || $gender === 'LAKI-LAKI') {
                        return 'Laki-laki';
                    }
                    if ($gender === 'P' || $gender === 'PEREMPUAN') {
                        return 'Perempuan';
                    }
                    return '-';
                })
                ->addColumn('origin_school', function ($row) {
                    return e($row->origin_school ?? '-');
                })
                ->addColumn('academic_year', function ($row) {
                    return e($row->track?->ppdbWave?->academicYear?->name ?? '-');
                })
                ->addColumn('track_name', function ($row) {
                    return e($row->track?->name ?? '-');
                })
                ->addColumn('translated_status', function ($row) {
                    $status = strtoupper((string) ($row->status ?? ''));
                    $map = [
                        'ACCEPTED' => ['Diterima', 'badge-light-success'],
                        'VERIFIED' => ['Terverifikasi', 'badge-light-primary'],
                        'SUBMITTED' => ['Menunggu Verifikasi', 'badge-light-warning'],
                        'PENDING' => ['Pending', 'badge-light-warning'],
                        'KTA_REVISION' => ['Revisi KTA', 'badge-light-info'],
                        'REJECTED' => ['Ditolak', 'badge-light-danger'],
                        'DRAFT' => ['Draft', 'badge-light-secondary'],
                    ];
                    [$label, $badgeClass] = $map[$status] ?? [e($status ?: '-'), 'badge-light-secondary'];
                    return "<span class='badge {$badgeClass} fw-bolder'>{$label}</span>";
                })
                ->addColumn('action', function ($row) {
                    $actionDetail = route('psb.show', $row->id);
                    return "<div class='d-flex justify-content-center'>" .
                        view('components.action.show', ['action' => $actionDetail, 'label' => 'Detail']) .
                        "</div>";
                })
                ->filterColumn('no_reg', function ($query, $keyword) {
                    $query->where('registration_code', 'like', "%{$keyword}%");
                })
                ->filterColumn('student_name', function ($query, $keyword) {
                    $query->where('name', 'like', "%{$keyword}%");
                })
                ->filterColumn('origin_school', function ($query, $keyword) {
                    $query->where('origin_school', 'like', "%{$keyword}%");
                })
                ->rawColumns(['action', 'translated_status'])
                ->make(true);
        }

        $academicYears = AcademicYear::orderBy('name', 'desc')->get();

        return view('admins.ppdb.show', compact('ppdb', 'academicYears'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Ppdb $ppdb)
    {
        if (!Auth::user()->can('Edit PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        return view('admins.ppdb.create-edit', [
            'ppdb' => $ppdb,
            'ppdbTypes' => PpdbType::where('is_active', true)->get(),
            'schools' =>  School::hasSchool()->orderBy('name', 'asc')->get()
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(PpdbRequest $request, Ppdb $ppdb)
    {
        if (!Auth::user()->can('Edit PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        $data = $request->validated();
        if ($request->hasFile('image')) {
            $data['image'] = 'storage/' . $request->file('image')->store('images/ppdb', 'public');
        }
        $ppdb->update($data);
        return redirect()->route('ppdb.index')->with('success', 'Data berhasil diubah');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Ppdb $ppdb)
    {
        if (!Auth::user()->can('Delete PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        file_exists($ppdb->image) ? unlink($ppdb->image) : null;
        $ppdb->delete();
        return redirect()->route('ppdb.index')->with('success', 'Data berhasil dihapus');
    }
}
