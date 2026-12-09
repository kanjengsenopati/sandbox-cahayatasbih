<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\PpdbRegistration;
use App\Models\PpdbTrack;
use App\Models\School;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AcademicController extends Controller
{
    /**
     * Display the unified academic page with tabs.
     */
    public function index(Request $request)
    {
        if (!Auth::user()->canany(['Manage Sekolah', 'Manage Tahun Ajaran', 'Manage Semester', 'Manage PPDB', 'Manage Kenaikan Kelas', 'Manage Kelulusan Santri'])) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }

        $schools = School::hasSchool()->with('adminSchool.admin')->orderBy('name', 'asc')->get();
        $schoolsGraduation = School::hasSchool()
            ->whereIn('type', [School::TYPE_SMP, School::TYPE_MA])
            ->orderBy('name', 'asc')
            ->get();

        $academicYears = AcademicYear::orderBy('name', 'asc')->get();

        // Find active and next academic year for strict migration & graduation filtering
        $activeAcademicYear = AcademicYear::where('is_active', true)->first();
        $nextAcademicYear = null;

        if ($activeAcademicYear) {
            $startYear = $activeAcademicYear->getStartYearSafe();
            if ($startYear) {
                $nextAcademicYear = AcademicYear::where('start_year', '>', $startYear)
                    ->orWhere('name', 'LIKE', ($startYear + 1) . '/%')
                    ->orderBy('name', 'asc')
                    ->first();
            }
            if (!$nextAcademicYear) {
                $nextAcademicYear = AcademicYear::where('id', '!=', $activeAcademicYear->id)
                    ->where('created_at', '>', $activeAcademicYear->created_at)
                    ->orderBy('name', 'asc')
                    ->first();
            }
        }

        $allAdmins = \App\Models\Admin::orderBy('name')->get();

        $activeTab = $request->input('tab', 'school');
        if ($activeTab === 'study') {
            $activeTab = 'psb';
        }

        // PSB Tab Data (Manajemen PSB terpadu di Modul Akademik)
        $psbQuery = PpdbRegistration::with(['user', 'track.school', 'track.ppdbWave.academicYear'])
            ->latest();

        if ($request->filled('academic_year')) {
            $psbQuery->whereHas('track.ppdbWave', function ($q) use ($request) {
                $q->where('academic_year_id', $request->academic_year);
            });
        }

        if ($request->filled('school_id') && $activeTab === 'psb') {
            $psbQuery->whereHas('track', function ($q) use ($request) {
                $q->where('school_id', $request->school_id);
            });
        } elseif ($request->filled('school_level')) {
            $psbQuery->whereHas('track.school', function ($q) use ($request) {
                $q->where('type', $request->school_level);
            });
        }

        if ($request->filled('track_type')) {
            $psbQuery->whereHas('track', function ($q) use ($request) {
                $q->where('registration_type', $request->track_type);
            });
        }

        if ($request->filled('status')) {
            $psbQuery->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $psbQuery->where(function ($q) use ($searchTerm) {
                $q->where('name', 'like', "%{$searchTerm}%")
                    ->orWhere('registration_code', 'like', "%{$searchTerm}%")
                    ->orWhere('parent_phone', 'like', "%{$searchTerm}%");
            });
        }

        $psbRegistrations = $psbQuery->paginate(15, ['*'], 'psb_page')->withQueryString();
        $psbSchools = School::orderBy('name')->get();
        $psbTrackTypes = [
            PpdbTrack::TYPE_UMUM => 'Umum (Non-Jamaah)',
            PpdbTrack::TYPE_JAMAAH => 'Jamaah MDTI',
            PpdbTrack::TYPE_ALUMNI => 'Alumni',
        ];
        $psbStatuses = [
            'DRAFT' => 'Draft',
            'SUBMITTED' => 'Menunggu Verifikasi',
            'VERIFIED' => 'Terverifikasi',
            'ACCEPTED' => 'Diterima',
            'REJECTED' => 'Ditolak',
        ];
        $psbStats = [
            'total' => PpdbRegistration::count(),
            'pending' => PpdbRegistration::whereIn('status', ['SUBMITTED', 'VERIFIED'])->count(),
            'accepted' => PpdbRegistration::where('status', 'ACCEPTED')->count(),
            'rejected' => PpdbRegistration::where('status', 'REJECTED')->count(),
        ];
        $psbExpandId = $request->query('expand');

        // Count active students awaiting classroom plotting (Siswa Baru PSB)
        $unassignedPsbCount = Student::whereNull('classroom_id')
            ->where('status', Student::STATUS_ACTIVE)
            ->hasSchool()
            ->count();

        return view('admins.academic.index', compact(
            'schools',
            'schoolsGraduation',
            'academicYears',
            'activeAcademicYear',
            'nextAcademicYear',
            'allAdmins',
            'activeTab',
            'psbRegistrations',
            'psbSchools',
            'psbTrackTypes',
            'psbStatuses',
            'psbStats',
            'psbExpandId',
            'unassignedPsbCount'
        ));
    }
}
