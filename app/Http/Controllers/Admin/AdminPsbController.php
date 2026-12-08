<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendToPushNotificationJob;
use App\Jobs\SendToWhatsappNotificationJob;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Contact;
use App\Models\PpdbRegistration;
use App\Models\PpdbTrack;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\SendNotifWaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminPsbController extends Controller
{
    /**
     * Display a listing of PSB registrations.
     * Features: Filtering, Searching, Statistics
     */
    public function index(Request $request)
    {
        return redirect()->route('academic.index', array_merge(['tab' => 'psb'], $request->query()));
    }

    /**
     * Redirect dedicated detail route to unified /psb expandable panel.
     */
    public function show($id)
    {
        $registration = PpdbRegistration::findOrFail($id);

        return redirect()->route('academic.index', [
            'tab' => 'psb',
            'search' => $registration->registration_code,
            'expand' => $registration->id,
        ]);
    }

    /**
     * Update the registration status (Accept or Reject).
     * If accepted, create a Student record automatically.
     */
    // public function updateStatus(Request $request, $id)
    // {
    //     $request->validate([
    //         'action' => 'required|in:ACCEPTED,REJECTED',
    //         'admin_note' => 'required_if:action,REJECTED|nullable|string|max:500',
    //         'classroom_id' => 'required_if:action,ACCEPTED|nullable|exists:classrooms,id',
    //     ], [
    //         'admin_note.required_if' => 'Alasan penolakan wajib diisi.',
    //         'classroom_id.required_if' => 'Kelas wajib dipilih untuk santri yang diterima.',
    //     ]);

    //     $registration = PpdbRegistration::with(['track.school', 'track.ppdbWave.academicYear', 'user'])->findOrFail($id);

    //     DB::beginTransaction();
    //     try {
    //         if ($request->action === PpdbRegistration::STATUS_ACCEPTED) {
    //             DB::transaction(function () use ($registration, $request) {
    //                 $student = $this->acceptRegistration($registration, $request);
    //                 $this->sendAcceptedNotifications($registration, $student);
    //             });

    //             return redirect()
    //                 ->route('psb.show', $registration->id)
    //                 ->with('success', 'Santri berhasil diterima dan data telah dimigrasikan ke sistem.');
    //         } else {
    //             // REJECTED
    //             $registration->update([
    //                 'status' => 'REJECTED',
    //                 'admin_note' => $request->admin_note,
    //             ]);

    //             DB::commit();
    //             return redirect()
    //                 ->route('psb.show', $id)
    //                 ->with('success', 'Pendaftaran telah ditolak.');
    //         }
    //     } catch (\Exception $e) {
    //         DB::rollBack();
    //         return redirect()
    //             ->back()
    //             ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
    //     }
    // }

    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'action' => 'required|in:ACCEPTED,REJECTED',
            'admin_note' => 'required_if:action,REJECTED|nullable|string|max:500',
            'classroom_id' => 'required_if:action,ACCEPTED|nullable|exists:classrooms,id',
        ], [
            'admin_note.required_if' => 'Alasan penolakan wajib diisi.',
            'classroom_id.required_if' => 'Kelas wajib dipilih untuk santri yang diterima.',
        ]);

        $registration = PpdbRegistration::with(['track.school', 'track.ppdbWave.academicYear', 'user'])
            ->findOrFail($id);

        try {
            DB::transaction(function () use ($request, $registration) {
                if ($request->action === PpdbRegistration::STATUS_ACCEPTED) {
                    $student = $this->acceptRegistration($registration, $request);
                    $this->sendAcceptedNotifications($registration, $student);
                }

                if ($request->action === PpdbRegistration::STATUS_REJECTED) {
                    $this->rejectRegistration($registration, $request);
                }
            });

            return redirect()
                ->route('psb.show', $registration->id)
                ->with('success', 'Status pendaftaran berhasil diperbarui.');
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    protected function rejectRegistration($registration, $request)
    {
        $registration->update([
            'status' => PpdbRegistration::STATUS_REJECTED,
            'admin_note' => $request->admin_note,
        ]);

        $this->sendRejectedNotifications($registration);
    }


    protected function acceptRegistration($registration, $request)
    {
        $registration->update([
            'status' => PpdbRegistration::STATUS_ACCEPTED,
            'admin_note' => $request->admin_note,
        ]);

        $student = $this->createStudentFromRegistration(
            $registration,
            $request->classroom_id
        );

        if ($registration->track?->installment_plan) {
            app(\App\Services\PsbBillingService::class)
                ->generateBillsForStudent($student, $registration->track);
        }

        return $student;
    }

    protected function sendAcceptedNotifications($registration, $student)
    {
        $messageWhatsapp = SendNotifWaService::sendMessageAcceptedPpdb($registration);

        \App\Services\NotificationService::sendFromTemplate(
            'ppdb_success',
            $student->user,
            [],
            $registration
        );

        dispatch(new SendToWhatsappNotificationJob(
            $student->user->phone,
            $messageWhatsapp
        ));

        Contact::whereIn('type', [
            Contact::TYPE_BENDAHARA,
            Contact::TYPE_SUPERADMIN,
        ])->each(function ($contact) use ($messageWhatsapp) {
            dispatch(new SendToWhatsappNotificationJob(
                $contact->phone,
                $messageWhatsapp
            ));
        });
    }

    protected function sendRejectedNotifications($registration)
    {
        $messageWhatsapp = SendNotifWaService::sendMessageRejectedPpdb($registration);

        \App\Services\NotificationService::sendFromTemplate(
            'ppdb_rejected',
            $registration->user,
            [],
            $registration
        );

        dispatch(new SendToWhatsappNotificationJob(
            $registration->user->phone,
            $messageWhatsapp
        ));
    }


    /**
     * Verify KTA for Jamaah track registrations.
     */
    public function verifyKta(Request $request, $userId)
    {
        $user = User::findOrFail($userId);

        $user->update([
            'status' => 'VERIFIED',
        ]);

        return redirect()
            ->back()
            ->with('success', 'KTA Jamaah berhasil diverifikasi.');
    }

    /**
     * Get classrooms for a specific school (AJAX endpoint).
     */
    public function getClassrooms($schoolId)
    {
        $classrooms = Classroom::where('school_id', $schoolId)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json($classrooms);
    }

    /**
     * Create a Student record from the PpdbRegistration data.
     */
    private function createStudentFromRegistration(PpdbRegistration $registration, $classroomId): Student
    {
        // Get the school from the track
        $schoolId = $registration->track->school_id ?? null;

        // Generate NIS (format: YYMM + 4 random digits)
        $nis = date('ym') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);

        // Build complete address
        $fullAddress = collect([
            $registration->address_street,
            'RT ' . $registration->rt . '/RW ' . $registration->rw,
            $registration->village,
            $registration->district,
            $registration->city,
            $registration->postal_code,
        ])->filter()->implode(', ');

        // Create the student
        return Student::create([
            'nisn' => $registration->nisn,
            'nis' => $nis,
            'user_id' => $registration->user_id,
            'school_id' => $schoolId,
            'classroom_id' => $classroomId,
            'name' => $registration->name,
            'born_place' => $registration->birth_place,
            'birth_date' => $registration->birth_date,
            'gender' => $registration->gender,
            'saldo' => 0,
            'avatar' => null,
            'is_blocked' => false,
            'daily_limit' => 50000, // Default daily limit
            'saving' => 0,
            'status' => Student::STATUS_ACTIVE,
            'address' => $fullAddress,
        ]);
    }
}
