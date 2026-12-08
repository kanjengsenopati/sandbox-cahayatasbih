<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\PpdbRegistration;
use App\Models\PpdbTrack;
use App\Models\PpdbWaves;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PsbSyncReceiverController extends Controller
{
    /**
     * Receive and idempotently upsert an ACCEPTED PSB registration into the Master App.
     *
     * Policy:
     * - Authenticates via X-API-KEY (hash_equals against config('services.psb.api_key')).
     * - Resolves School by natural key (slug -> fallback type); returns 422 if unknown.
     * - Upserts User (ACTIVE), PpdbRegistration (ACCEPTED), and Student (ACTIVE).
     * - Does NOT auto-generate bills (managed manually by Bendahara).
     */
    public function sync(Request $request): JsonResponse
    {
        $expectedKey = (string) config('services.psb.api_key', '');
        $providedKey = (string) $request->header('X-API-KEY', '');

        if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: X-API-KEY tidak valid.',
            ], 401);
        }

        $validated = $request->validate([
            'schema_version' => 'nullable|string|max:20',
            'idempotency_key' => 'nullable|string|max:100',
            'registration.registration_code' => 'required|string|max:100',
            'registration.status' => 'nullable|string|max:40',
            'registration.payment_status' => 'nullable|string|max:40',
            'registration.admin_note' => 'nullable|string|max:2000',
            'registration.is_mdti_member' => 'nullable|boolean',
            'registration.mdti_branch' => 'nullable|string|max:255',
            'registration.mdti_group' => 'nullable|string|max:100',
            'registration.kta_url' => 'nullable|string|max:500',
            'registration.family_card_file_url' => 'nullable|string|max:500',
            'registration.birth_certificate_file_url' => 'nullable|string|max:500',
            'school.slug' => 'nullable|string|max:100',
            'school.type' => 'nullable|string|max:50',
            'school.name' => 'nullable|string|max:255',
            'wave.name' => 'nullable|string|max:255',
            'wave.academic_year' => 'nullable|string|max:100',
            'track.registration_type' => 'nullable|string|in:UMUM,JAMAAH,ALUMNI',
            'track.registration_fee' => 'nullable|integer|min:0',
            'student.name' => 'required|string|max:255',
            'student.nisn' => 'nullable|string|max:30',
            'student.nik' => 'nullable|string|max:30',
            'student.birth_place' => 'required|string|max:255',
            'student.birth_date' => 'required|date',
            'student.gender' => 'required|in:L,P',
            'student.child_order' => 'nullable|integer|min:1|max:30',
            'student.height_cm' => 'nullable|integer|min:30|max:250',
            'student.weight_kg' => 'nullable|integer|min:5|max:250',
            'student.phone' => 'nullable|string|max:30',
            'student.email' => 'nullable|email|max:255',
            'student.address.street' => 'nullable|string|max:500',
            'student.address.rt' => 'nullable|string|max:10',
            'student.address.rw' => 'nullable|string|max:10',
            'student.address.village' => 'nullable|string|max:255',
            'student.address.district' => 'nullable|string|max:255',
            'student.address.city' => 'nullable|string|max:255',
            'student.address.postal_code' => 'nullable|string|max:20',
            'student.origin_school' => 'nullable|string|max:255',
            'student.origin_school_address' => 'nullable|string|max:500',
            'student.medical_history' => 'nullable|string|max:1000',
            'student.achievements' => 'nullable|string|max:1000',
            'student.gov_assistance' => 'nullable|string|max:255',
            'student.hobby' => 'nullable|string|max:255',
            'student.ambition' => 'nullable|string|max:255',
            'student.motivation' => 'nullable|string|max:2000',
            'parent.kk_number' => 'nullable|string|max:30',
            'parent.father_name' => 'required|string|max:255',
            'parent.father_nik' => 'nullable|string|max:30',
            'parent.father_status' => 'nullable|string|max:50',
            'parent.father_job' => 'nullable|string|max:255',
            'parent.mother_name' => 'required|string|max:255',
            'parent.mother_nik' => 'nullable|string|max:30',
            'parent.mother_status' => 'nullable|string|max:50',
            'parent.mother_job' => 'nullable|string|max:255',
            'parent.phone' => 'required|string|max:30',
        ]);

        // 1. Resolve School by natural key (slug first, then type)
        $schoolSlug = $request->input('school.slug');
        $schoolType = $request->input('school.type');

        $school = null;
        if (!empty($schoolSlug)) {
            $school = School::where('slug', $schoolSlug)->first();
        }
        if (!$school && !empty($schoolType)) {
            $school = School::where('type', strtoupper($schoolType))->first();
        }

        if (!$school) {
            return response()->json([
                'success' => false,
                'message' => "Unit sekolah dengan slug '{$schoolSlug}' / tipe '{$schoolType}' tidak ditemukan di Aplikasi Utama.",
            ], 422);
        }

        try {
            $result = DB::transaction(function () use ($request, $school) {
                $regData = $request->input('registration', []);
                $waveData = $request->input('wave', []);
                $trackData = $request->input('track', []);
                $studentData = $request->input('student', []);
                $addressData = $studentData['address'] ?? [];
                $parentData = $request->input('parent', []);

                // 2. Resolve or create AcademicYear, Wave, and Track by natural keys
                $academicYearName = $waveData['academic_year'] ?? (now()->year . '/' . (now()->year + 1));
                $academicYear = AcademicYear::where('name', $academicYearName)->first()
                    ?? AcademicYear::where('is_active', true)->first()
                    ?? AcademicYear::create([
                        'name' => $academicYearName,
                        'is_active' => true,
                    ]);

                $waveName = $waveData['name'] ?? ('Gelombang 1 (' . $academicYear->name . ')');
                $wave = PpdbWaves::where('academic_year_id', $academicYear->id)
                    ->where('name', $waveName)
                    ->first()
                    ?? PpdbWaves::where('is_active', true)->first()
                    ?? PpdbWaves::create([
                        'academic_year_id' => $academicYear->id,
                        'name' => $waveName,
                        'start_date' => now()->toDateString(),
                        'end_date' => now()->addMonths(3)->toDateString(),
                        'is_active' => true,
                    ]);

                $regType = strtoupper((string) ($trackData['registration_type'] ?? PpdbTrack::TYPE_UMUM));
                $track = PpdbTrack::firstOrCreate(
                    [
                        'ppdb_wave_id' => $wave->id,
                        'school_id' => $school->id,
                        'registration_type' => $regType,
                    ],
                    [
                        'registration_fee' => (int) ($trackData['registration_fee'] ?? 0),
                        'quota' => 100,
                        'is_open' => true,
                    ]
                );

                // 3. Upsert Parent User by normalized phone (08...)
                $normalizedPhone = $this->normalizePhone((string) $parentData['phone']);
                $user = User::where('phone', $normalizedPhone)->first();

                if (!$user) {
                    $user = User::create([
                        'name' => $parentData['father_name'],
                        'phone' => $normalizedPhone,
                        'password' => Hash::make(Str::random(16)),
                        'gender' => 'L',
                        'is_active' => true,
                        'status' => 'ACTIVE',
                        'kta' => $regData['kta_url'] ?? null,
                        'member_branch' => $regData['mdti_branch'] ?? null,
                        'member_group' => $regData['mdti_group'] ?? null,
                    ]);
                } else {
                    $updateUser = [
                        'status' => 'ACTIVE',
                        'is_active' => true,
                    ];
                    if (!empty($regData['kta_url']) && empty($user->kta)) {
                        $updateUser['kta'] = $regData['kta_url'];
                    }
                    if (!empty($regData['mdti_branch']) && empty($user->member_branch)) {
                        $updateUser['member_branch'] = $regData['mdti_branch'];
                    }
                    if (!empty($regData['mdti_group']) && empty($user->member_group)) {
                        $updateUser['member_group'] = $regData['mdti_group'];
                    }
                    $user->update($updateUser);
                }

                // 4. Idempotent Upsert PpdbRegistration by registration_code
                $registrationCode = (string) $regData['registration_code'];
                $registration = PpdbRegistration::updateOrCreate(
                    ['registration_code' => $registrationCode],
                    [
                        'user_id' => $user->id,
                        'ppdb_track_id' => $track->id,
                        'status' => PpdbRegistration::STATUS_ACCEPTED,
                        'payment_status' => $regData['payment_status'] ?? 'UNPAID',
                        'admin_note' => $regData['admin_note'] ?? null,
                        'name' => $studentData['name'],
                        'nisn' => $studentData['nisn'] ?? null,
                        'nik' => $studentData['nik'] ?? null,
                        'birth_place' => $studentData['birth_place'],
                        'birth_date' => $studentData['birth_date'],
                        'gender' => $studentData['gender'],
                        'child_order' => $studentData['child_order'] ?? null,
                        'height_cm' => $studentData['height_cm'] ?? null,
                        'weight_kg' => $studentData['weight_kg'] ?? null,
                        'student_phone' => isset($studentData['phone']) ? $this->normalizePhone((string) $studentData['phone']) : null,
                        'student_email' => $studentData['email'] ?? null,
                        'address_street' => $addressData['street'] ?? null,
                        'rt' => $addressData['rt'] ?? null,
                        'rw' => $addressData['rw'] ?? null,
                        'village' => $addressData['village'] ?? null,
                        'district' => $addressData['district'] ?? null,
                        'city' => $addressData['city'] ?? null,
                        'postal_code' => $addressData['postal_code'] ?? null,
                        'kk_number' => $parentData['kk_number'] ?? null,
                        'father_name' => $parentData['father_name'],
                        'father_nik' => $parentData['father_nik'] ?? null,
                        'father_status' => $parentData['father_status'] ?? 'alive',
                        'father_job' => $parentData['father_job'] ?? null,
                        'mother_name' => $parentData['mother_name'],
                        'mother_nik' => $parentData['mother_nik'] ?? null,
                        'mother_status' => $parentData['mother_status'] ?? 'alive',
                        'mother_job' => $parentData['mother_job'] ?? null,
                        'parent_phone' => $normalizedPhone,
                        'is_mdti_member' => (bool) ($regData['is_mdti_member'] ?? false),
                        'mdti_branch' => $regData['mdti_branch'] ?? null,
                        'mdti_group' => $regData['mdti_group'] ?? null,
                        'origin_school' => $studentData['origin_school'] ?? null,
                        'origin_school_address' => $studentData['origin_school_address'] ?? null,
                        'medical_history' => $studentData['medical_history'] ?? null,
                        'achievements' => $studentData['achievements'] ?? null,
                        'gov_assistance' => $studentData['gov_assistance'] ?? null,
                        'hobby' => $studentData['hobby'] ?? null,
                        'ambition' => $studentData['ambition'] ?? null,
                        'motivation' => $studentData['motivation'] ?? null,
                        'kta' => $regData['kta_url'] ?? null,
                        'family_card_file' => $regData['family_card_file_url'] ?? null,
                        'birth_certificate_file' => $regData['birth_certificate_file_url'] ?? null,
                    ]
                );

                // 5. Idempotent FirstOrCreate Student (ACTIVE) — NO auto-generated bills (Bendahara manual)
                $fullAddress = implode(', ', array_filter([
                    $addressData['street'] ?? null,
                    !empty($addressData['rt']) ? 'RT ' . $addressData['rt'] : null,
                    !empty($addressData['rw']) ? 'RW ' . $addressData['rw'] : null,
                    !empty($addressData['village']) ? 'Desa/Kel. ' . $addressData['village'] : null,
                    !empty($addressData['district']) ? 'Kec. ' . $addressData['district'] : null,
                    $addressData['city'] ?? null,
                ])) ?: '-';

                $existingStudent = Student::where('user_id', $user->id)
                    ->where('school_id', $school->id)
                    ->where('name', $studentData['name'])
                    ->whereDate('birth_date', $studentData['birth_date'])
                    ->first();

                $wasStudentCreated = false;
                if ($existingStudent) {
                    $student = $existingStudent;
                    $student->update(array_filter([
                        'nisn' => $student->nisn ?: ($studentData['nisn'] ?? null),
                        'address' => $student->address ?: $fullAddress,
                    ], fn($v) => $v !== null));
                } else {
                    $student = Student::create([
                        'user_id' => $user->id,
                        'school_id' => $school->id,
                        'classroom_id' => null,
                        'nisn' => $studentData['nisn'] ?? null,
                        'name' => $studentData['name'],
                        'born_place' => $studentData['birth_place'],
                        'birth_date' => $studentData['birth_date'],
                        'gender' => $studentData['gender'],
                        'address' => $fullAddress,
                        'status' => Student::STATUS_ACTIVE,
                    ]);
                    $wasStudentCreated = true;
                }

                return [
                    'registration' => $registration,
                    'student' => $student,
                    'user' => $user,
                    'was_student_created' => $wasStudentCreated,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => "Pendaftar {$result['registration']->registration_code} berhasil disinkronkan ke Aplikasi Utama.",
                'data' => [
                    'registration_code' => $result['registration']->registration_code,
                    'registration_id' => $result['registration']->id,
                    'student_id' => $result['student']->id,
                    'user_id' => $result['user']->id,
                    'was_student_created' => $result['was_student_created'],
                ],
            ], 200);
        } catch (\Throwable $e) {
            Log::error('PsbSyncReceiverController::sync failed', [
                'registration_code' => $request->input('registration.registration_code'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses sinkronisasi PSB: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function normalizePhone(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($clean, '62')) {
            return '0' . substr($clean, 2);
        }
        if ($clean !== '' && !str_starts_with($clean, '0')) {
            return '0' . $clean;
        }
        return $clean;
    }
}
