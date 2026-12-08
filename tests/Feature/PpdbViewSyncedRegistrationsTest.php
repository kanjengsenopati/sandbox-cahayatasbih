<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Admin;
use App\Models\Ppdb;
use App\Models\PpdbRegistration;
use App\Models\PpdbTrack;
use App\Models\PpdbWaves;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PpdbViewSyncedRegistrationsTest extends TestCase
{
    private Admin $admin;
    private School $maSchool;
    private AcademicYear $year2025;
    private AcademicYear $year2026;
    private Ppdb $legacyPpdbCard;
    private PpdbRegistration $syncedRegistration;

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
            'is_active' => false,
        ]);

        $this->year2026 = AcademicYear::create([
            'name' => '2026/2027',
            'is_active' => true,
        ]);

        $this->maSchool = School::create([
            'name' => 'MA Unggulan Cahaya Tasbih',
            'type' => School::TYPE_MA,
            'slug' => 'ma-unggulan',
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
            'origin_school' => 'SMP Negeri 1 Semarang',
            'parent_phone' => '081225129109',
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
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('schools', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('type')->nullable();
            $table->string('slug')->nullable();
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
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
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
            $table->string('gender')->nullable();
            $table->string('origin_school')->nullable();
            $table->string('parent_phone')->nullable();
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
    }

    public function test_ppdb_show_ajax_returns_synced_registrations_across_academic_years_and_links_to_psb_detail(): void
    {
        $response = $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('ppdb.show', $this->legacyPpdbCard->id));

        $response->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.no_reg', 'REG-2026-MRJ7F')
            ->assertJsonPath('data.0.student_name', 'SISWANTO SENOPATI')
            ->assertJsonPath('data.0.gender', 'Laki-laki')
            ->assertJsonPath('data.0.origin_school', 'SMP Negeri 1 Semarang')
            ->assertJsonPath('data.0.academic_year', '2026/2027')
            ->assertJsonPath('data.0.track_name', 'Jalur Jamaah');

        $actionHtml = $response->json('data.0.action');
        $this->assertStringContainsString(route('psb.show', $this->syncedRegistration->id), $actionHtml);
        $this->assertStringContainsString('Diterima', $response->json('data.0.translated_status'));
    }

    public function test_ppdb_show_ajax_filters_by_academic_year_id(): void
    {
        $emptyResponse = $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('ppdb.show', [
                'ppdb' => $this->legacyPpdbCard->id,
                'academic_year_id' => $this->year2025->id,
            ]));

        $emptyResponse->assertStatus(200)
            ->assertJsonPath('recordsTotal', 0);

        $matchedResponse = $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('ppdb.show', [
                'ppdb' => $this->legacyPpdbCard->id,
                'academic_year_id' => $this->year2026->id,
            ]));

        $matchedResponse->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1);
    }

    public function test_legacy_ppdb_registration_show_redirects_to_modern_psb_detail(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('ppdb-registration.show', $this->syncedRegistration->id));

        $response->assertRedirect(route('psb.show', $this->syncedRegistration->id));
    }
}
