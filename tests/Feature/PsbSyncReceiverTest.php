<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Bill;
use App\Models\PpdbRegistration;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PsbSyncReceiverTest extends TestCase
{
    private School $smpSchool;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.psb.api_key' => 'secret-psb-sync-key',
        ]);

        $this->createMinimalTestingSchema();

        // Execute our new idempotent migration directly to verify it empirically
        $migration = require database_path('migrations/2026_12_08_214500_add_psb_sync_fields_to_ppdb_registrations_table.php');
        $migration->up();

        AcademicYear::create([
            'name' => '2026/2027',
            'is_active' => true,
        ]);

        $this->smpSchool = School::create([
            'name' => 'SMP PPTQ Cahaya Tasbih',
            'type' => School::TYPE_SMP,
            'slug' => 'smp',
        ]);
    }

    private function createMinimalTestingSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('academic_years', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('schools', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('type')->nullable();
            $table->string('slug')->nullable();
            $table->string('address')->nullable();
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->string('icon_name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ppdb_waves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('academic_year_id');
            $table->string('name');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ppdb_tracks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ppdb_wave_id');
            $table->uuid('school_id');
            $table->string('registration_type');
            $table->string('name')->nullable();
            $table->bigInteger('registration_fee')->default(0);
            $table->integer('quota')->default(0);
            $table->boolean('is_open')->default(true);
            $table->string('close_reason')->nullable();
            $table->string('link_whatsapp_group')->nullable();
            $table->uuid('bill_type_id')->nullable();
            $table->json('installment_plan')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('gender')->nullable();
            $table->string('password');
            $table->string('status')->default('PENDING');
            $table->string('kta')->nullable();
            $table->string('member_branch')->nullable();
            $table->string('member_group')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ppdb_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('ppdb_track_id');
            $table->string('registration_code')->unique();
            $table->string('status')->default('PENDING');
            $table->string('payment_status')->default('UNPAID');
            $table->string('payment_proof')->nullable();
            $table->text('admin_note')->nullable();
            $table->string('name');
            $table->string('nisn')->nullable();
            $table->string('nik')->nullable();
            $table->string('birth_place');
            $table->date('birth_date');
            $table->string('gender');
            $table->string('student_phone')->nullable();
            $table->string('student_email')->nullable();
            $table->string('address_street')->nullable();
            $table->string('rt', 10)->nullable();
            $table->string('rw', 10)->nullable();
            $table->string('village')->nullable();
            $table->string('district')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('kk_number')->nullable();
            $table->string('father_name')->nullable();
            $table->string('father_nik')->nullable();
            $table->string('father_status')->nullable();
            $table->string('father_job')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('mother_nik')->nullable();
            $table->string('mother_status')->nullable();
            $table->string('mother_job')->nullable();
            $table->string('parent_phone')->nullable();
            $table->boolean('is_mdti_member')->default(false);
            $table->string('mdti_branch')->nullable();
            $table->string('mdti_group')->nullable();
            $table->string('origin_school')->nullable();
            $table->text('origin_school_address')->nullable();
            $table->text('medical_history')->nullable();
            $table->text('achievements')->nullable();
            $table->string('gov_assistance')->nullable();
            $table->string('hobby')->nullable();
            $table->string('ambition')->nullable();
            $table->text('motivation')->nullable();
            $table->string('kta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('school_id')->nullable();
            $table->uuid('classroom_id')->nullable();
            $table->string('nisn')->nullable();
            $table->string('nis')->nullable();
            $table->string('name');
            $table->string('born_place')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender')->nullable();
            $table->string('barcode')->nullable();
            $table->string('asrama_name')->nullable();
            $table->uuid('asrama_host_id')->nullable();
            $table->string('status')->default('ACTIVE');
            $table->text('address')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('student_id');
            $table->bigInteger('amount')->default(0);
            $table->string('status')->default('UNPAID');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('event')->nullable();
            $table->string('causer_type')->nullable();
            $table->string('causer_id')->nullable();
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });
    }

    private function samplePayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'schema_version' => '1.0',
            'idempotency_key' => 'REG-2026-SYNC99',
            'registration' => [
                'registration_code' => 'REG-2026-SYNC99',
                'status' => 'ACCEPTED',
                'payment_status' => 'UNPAID',
                'admin_note' => 'Lulus seleksi PSB',
                'is_mdti_member' => false,
                'family_card_file_url' => 'https://psb.cahayatasbih.or.id/storage/images/kk_files/kk_1.jpg',
                'birth_certificate_file_url' => 'https://psb.cahayatasbih.or.id/storage/images/birth_certificates/akta_1.pdf',
            ],
            'school' => [
                'slug' => 'smp',
                'type' => 'SMP',
                'name' => 'SMP PPTQ Cahaya Tasbih',
            ],
            'wave' => [
                'name' => 'Gelombang 1 (2026/2027)',
                'academic_year' => '2026/2027',
            ],
            'track' => [
                'registration_type' => 'UMUM',
                'registration_fee' => 0,
            ],
            'student' => [
                'name' => 'Ahmad Zaki',
                'nisn' => '0123456789',
                'nik' => '3321012345670001',
                'birth_place' => 'Demak',
                'birth_date' => '2014-03-20',
                'gender' => 'L',
                'child_order' => 2,
                'height_cm' => 148,
                'weight_kg' => 39,
                'phone' => '+62 812 3456 7890',
                'address' => [
                    'street' => 'Jl. Pantura Km 14',
                    'rt' => '001',
                    'rw' => '002',
                    'village' => 'SARI',
                    'district' => 'GAJAH',
                    'city' => 'KABUPATEN DEMAK',
                ],
                'origin_school' => 'SDN 1 Demak',
            ],
            'parent' => [
                'kk_number' => '3321010101010001',
                'father_name' => 'H. Ahmad',
                'mother_name' => 'Hj. Fatimah',
                'phone' => '+62 813 9999 8888',
            ],
        ], $overrides);
    }

    public function test_rejects_missing_or_invalid_api_key_with_401(): void
    {
        $this->postJson('/api/v1/psb/registrations/sync', $this->samplePayload())
            ->assertStatus(401)
            ->assertJson(['success' => false]);

        $this->postJson('/api/v1/psb/registrations/sync', $this->samplePayload(), [
            'X-API-KEY' => 'wrong-key',
        ])
            ->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_rejects_unknown_school_slug_with_422(): void
    {
        $payload = $this->samplePayload([
            'school' => [
                'slug' => 'smk-tidak-ada',
                'type' => 'SMK',
            ],
        ]);

        $this->postJson('/api/v1/psb/registrations/sync', $payload, [
            'X-API-KEY' => 'secret-psb-sync-key',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertDatabaseCount('ppdb_registrations', 0);
        $this->assertDatabaseCount('students', 0);
    }

    public function test_upserts_user_registration_and_student_without_auto_generating_bills_and_is_idempotent(): void
    {
        $headers = [
            'X-API-KEY' => 'secret-psb-sync-key',
            'X-Idempotency-Key' => 'REG-2026-SYNC99',
            'X-Sync-Target' => 'staging',
        ];

        // 1. First sync creates User, PpdbRegistration, and Student (ACTIVE), 0 Bills
        $res1 = $this->postJson('/api/v1/psb/registrations/sync', $this->samplePayload(), $headers);
        $res1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.registration_code', 'REG-2026-SYNC99')
            ->assertJsonPath('data.was_student_created', true);

        $user = User::where('phone', '081399998888')->first();
        $this->assertNotNull($user);
        $this->assertSame('ACTIVE', $user->status);

        $reg = PpdbRegistration::where('registration_code', 'REG-2026-SYNC99')->first();
        $this->assertNotNull($reg);
        $this->assertSame(PpdbRegistration::STATUS_ACCEPTED, $reg->status);
        $this->assertSame(2, $reg->child_order);
        $this->assertSame(148, $reg->height_cm);
        $this->assertSame(39, $reg->weight_kg);
        $this->assertSame('https://psb.cahayatasbih.or.id/storage/images/birth_certificates/akta_1.pdf', $reg->birth_certificate_file);

        $student = Student::where('user_id', $user->id)->where('school_id', $this->smpSchool->id)->first();
        $this->assertNotNull($student);
        $this->assertSame(Student::STATUS_ACTIVE, $student->status);

        // Policy Q2: NO auto-generated bills
        $this->assertSame(0, Bill::count());

        // 2. Second sync with same registration_code must be idempotent (no duplicate Student / Registration)
        $res2 = $this->postJson('/api/v1/psb/registrations/sync', $this->samplePayload(), $headers);
        $res2->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.was_student_created', false);

        $this->assertDatabaseCount('ppdb_registrations', 1);
        $this->assertDatabaseCount('students', 1);
        $this->assertSame(0, Bill::count());
    }
}
