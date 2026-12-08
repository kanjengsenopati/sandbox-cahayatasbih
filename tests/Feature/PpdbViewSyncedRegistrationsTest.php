<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Admin;
use App\Models\Classroom;
use App\Models\Ppdb;
use App\Models\PpdbRegistration;
use App\Models\PpdbTrack;
use App\Models\PpdbWaves;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassroomHistory;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PpdbViewSyncedRegistrationsTest extends TestCase
{
    private Admin $admin;
    private School $maSchool;
    private AcademicYear $year2025;
    private AcademicYear $year2026;
    private Classroom $class10A;
    private Ppdb $legacyPpdbCard;
    private PpdbRegistration $syncedRegistration;
    private Student $unassignedStudent;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);

        $this->createMinimalTestingSchema();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        Gate::before(fn () => true);

        $this->admin = Admin::create([
            'name' => 'Super Admin Test',
            'email' => 'admin@test.local',
            'phone' => '081200000001',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->year2025 = AcademicYear::create([
            'name' => '2025/2026',
            'is_active' => true,
        ]);

        $this->year2026 = AcademicYear::create([
            'name' => '2026/2027',
            'is_active' => false,
        ]);

        $this->maSchool = School::create([
            'name' => 'MA Unggulan Cahaya Tasbih',
            'type' => School::TYPE_MA,
            'slug' => 'ma-unggulan',
        ]);

        $this->class10A = Classroom::create([
            'school_id' => $this->maSchool->id,
            'name' => '10A',
        ]);

        $this->legacyPpdbCard = Ppdb::create([
            'name' => 'MA Unggulan Cahaya Tasbih',
            'academic_year_id' => $this->year2025->id,
            'school_id' => $this->maSchool->id,
            'capacity' => 100,
            'slug' => 'ma-unggulan-cahaya-tasbih',
            'is_active' => true,
        ]);

        $wave2026 = PpdbWaves::create([
            'academic_year_id' => $this->year2026->id,
            'name' => 'Gelombang 1',
            'is_active' => true,
        ]);

        $trackJamaah = PpdbTrack::create([
            'ppdb_wave_id' => $wave2026->id,
            'school_id' => $this->maSchool->id,
            'registration_type' => PpdbTrack::TYPE_JAMAAH,
            'name' => 'Jalur Jamaah',
            'quota' => 50,
            'is_open' => true,
        ]);

        $parent = User::create([
            'name' => 'Wali Siswanto',
            'phone' => '081225129109',
            'password' => bcrypt('secret'),
            'status' => 'ACTIVE',
            'is_active' => true,
        ]);

        $this->syncedRegistration = PpdbRegistration::create([
            'user_id' => $parent->id,
            'ppdb_track_id' => $trackJamaah->id,
            'registration_code' => 'REG-2026-MRJ7F',
            'status' => PpdbRegistration::STATUS_ACCEPTED,
            'payment_status' => 'PAID',
            'name' => 'SISWANTO SENOPATI',
            'gender' => 'L',
            'child_order' => 2,
            'height_cm' => 165,
            'weight_kg' => 52,
            'father_name' => 'Bapak Siswanto',
            'mother_name' => 'Ibu Siswanto',
            'origin_school' => 'SMP Negeri 1 Semarang',
            'parent_phone' => '081225129109',
        ]);

        $this->unassignedStudent = Student::create([
            'user_id' => $parent->id,
            'school_id' => $this->maSchool->id,
            'classroom_id' => null,
            'nis' => '20260001',
            'nisn' => '0012345678',
            'name' => 'SISWANTO SENOPATI',
            'gender' => 'L',
            'status' => Student::STATUS_ACTIVE,
        ]);
    }

    private function createMinimalTestingSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('admins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('role_id')->nullable();
            $table->uuid('school_id')->nullable();
            $table->uuid('outlet_id')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('access_scope')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->integer('start_year')->nullable();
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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('classrooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('school_id');
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ppdbs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->uuid('ppdb_type_id')->nullable();
            $table->uuid('academic_year_id')->nullable();
            $table->uuid('school_id');
            $table->integer('capacity')->default(0);
            $table->string('slug')->nullable();
            $table->boolean('is_active')->default(true);
            $table->bigInteger('register_fee')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ppdb_waves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('academic_year_id');
            $table->string('name');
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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('status')->default('PENDING');
            $table->boolean('is_active')->default(true);
            $table->string('kta')->nullable();
            $table->string('member_branch')->nullable();
            $table->string('member_group')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('school_id')->nullable();
            $table->uuid('classroom_id')->nullable();
            $table->uuid('asrama_id')->nullable();
            $table->uuid('asrama_host_id')->nullable();
            $table->string('asrama_name')->nullable();
            $table->string('nis')->nullable();
            $table->string('nisn')->nullable();
            $table->string('name');
            $table->string('gender')->nullable();
            $table->string('barcode')->nullable();
            $table->bigInteger('saldo')->default(0);
            $table->string('status')->default('ACTIVE');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('student_classroom_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('student_id');
            $table->uuid('classroom_id');
            $table->uuid('academic_year_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('payment_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('bill_type_id')->nullable();
            $table->string('type')->nullable();
            $table->string('gender')->nullable();
            $table->string('jamaah_status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bill_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('academic_year_id')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('payment_rate_classrooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_rate_id');
            $table->uuid('classroom_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('bill_type_id')->nullable();
            $table->uuid('student_id');
            $table->uuid('classroom_id')->nullable();
            $table->uuid('academic_year_id')->nullable();
            $table->string('month')->nullable();
            $table->bigInteger('amount')->default(0);
            $table->bigInteger('paid_amount')->default(0);
            $table->string('status')->default('UNPAID');
            $table->integer('year')->nullable();
            $table->uuid('payment_rate_item_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ppdb_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('ppdb_track_id');
            $table->string('registration_code');
            $table->string('status')->default('PENDING');
            $table->string('payment_status')->default('UNPAID');
            $table->string('name');
            $table->string('nisn')->nullable();
            $table->string('nik')->nullable();
            $table->string('birth_place')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender')->nullable();
            $table->integer('child_order')->nullable();
            $table->integer('height_cm')->nullable();
            $table->integer('weight_kg')->nullable();
            $table->string('address_street')->nullable();
            $table->string('rt')->nullable();
            $table->string('rw')->nullable();
            $table->string('village')->nullable();
            $table->string('district')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('kk_number')->nullable();
            $table->string('father_name')->nullable();
            $table->string('father_job')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('mother_job')->nullable();
            $table->string('origin_school')->nullable();
            $table->string('parent_phone')->nullable();
            $table->boolean('is_mdti_member')->default(false);
            $table->string('mdti_branch')->nullable();
            $table->string('mdti_group')->nullable();
            $table->string('kta')->nullable();
            $table->string('family_card_file')->nullable();
            $table->string('birth_certificate_file')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description')->nullable();
            $table->string('subject_type')->nullable();
            $table->string('event')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('causer_type')->nullable();
            $table->string('causer_id')->nullable();
            $table->text('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->string('model_id');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->string('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('menu_navigations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->string('url')->nullable();
            $table->string('icon')->nullable();
            $table->string('permission')->nullable();
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sub_menu_navigations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('menu_navigation_id')->nullable();
            $table->string('name')->nullable();
            $table->string('url')->nullable();
            $table->string('permission')->nullable();
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('admin_schools', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('admin_id');
            $table->uuid('school_id');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_ppdb_and_psb_routes_redirect_to_academic_psb_tab(): void
    {
        $this->actingAs($this->admin)
            ->get(route('ppdb.index'))
            ->assertRedirect(route('academic.index', ['tab' => 'psb']));

        $this->actingAs($this->admin)
            ->get(route('ppdb.show', $this->legacyPpdbCard->id))
            ->assertRedirect(route('academic.index', ['tab' => 'psb', 'school_id' => $this->maSchool->id]));

        $this->actingAs($this->admin)
            ->get(route('psb.index'))
            ->assertRedirect(route('academic.index', ['tab' => 'psb']));

        $expectedDetailRedirect = route('academic.index', [
            'tab' => 'psb',
            'search' => $this->syncedRegistration->registration_code,
            'expand' => $this->syncedRegistration->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('psb.show', $this->syncedRegistration->id))
            ->assertRedirect($expectedDetailRedirect);

        $this->actingAs($this->admin)
            ->get(route('ppdb-registration.show', $this->syncedRegistration->id))
            ->assertRedirect($expectedDetailRedirect);
    }

    public function test_academic_page_replaces_study_tab_with_psb_tab_and_expandable_panel(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('academic.index', [
                'tab' => 'psb',
                'school_id' => $this->maSchool->id,
                'expand' => $this->syncedRegistration->id,
            ]));

        $response->assertStatus(200)
            ->assertDontSee('Data Mata Pelajaran')
            ->assertSee('Daftar Pendaftaran PSB')
            ->assertSee('Plotting Siswa Baru (PSB)')
            ->assertSee('REG-2026-MRJ7F')
            ->assertSee('SISWANTO SENOPATI')
            ->assertSee('psb-detail-' . $this->syncedRegistration->id)
            ->assertSee('Anak ke-2')
            ->assertSee('165 cm')
            ->assertSee('52 kg')
            ->assertSee('https://wa.me/6281225129109');
    }

    public function test_grade_promotion_lists_and_plots_unassigned_psb_students_to_classroom(): void
    {
        // 1. Verify unassigned PSB student appears in Migrasi Siswa (mode: new_student)
        $listResponse = $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('grade-promotion.index', [
                'migration_type' => 'new_student',
                'school_id' => $this->maSchool->id,
            ]));

        $listResponse->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.name', 'SISWANTO SENOPATI');
        $this->assertStringContainsString('Belum Diplot (PSB)', (string) $listResponse->json('data.0.classroom'));

        // 2. Plot student into classroom 10A for TA 2026/2027
        $storeResponse = $this->actingAs($this->admin)
            ->post(route('grade-promotion.store'), [
                'migration_type' => 'new_student',
                'student_ids' => [$this->unassignedStudent->id],
                'new_classroom_id' => $this->class10A->id,
                'academic_year_id' => $this->year2026->id,
            ]);

        $storeResponse->assertRedirect(route('academic.index', ['tab' => 'grade-promotion']));

        $this->unassignedStudent->refresh();
        $this->assertEquals($this->class10A->id, $this->unassignedStudent->classroom_id);
        $this->assertEquals($this->maSchool->id, $this->unassignedStudent->school_id);
        $this->assertEquals(1, StudentClassroomHistory::where('student_id', $this->unassignedStudent->id)
            ->where('classroom_id', $this->class10A->id)
            ->where('academic_year_id', $this->year2026->id)
            ->count());

        // 3. After plotting, student is no longer in unassigned queue
        $afterPlotResponse = $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('grade-promotion.index', [
                'migration_type' => 'new_student',
                'school_id' => $this->maSchool->id,
            ]));

        $afterPlotResponse->assertStatus(200)
            ->assertJsonPath('recordsTotal', 0);
    }
}
