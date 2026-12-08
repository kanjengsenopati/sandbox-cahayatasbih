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
            'child_order' => 2,
            'height_cm' => 165,
            'weight_kg' => 52,
            'father_name' => 'Bapak Siswanto',
            'mother_name' => 'Ibu Siswanto',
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
    }

    public function test_legacy_ppdb_routes_redirect_to_unified_psb_page(): void
    {
        $this->actingAs($this->admin)
            ->get(route('ppdb.index'))
            ->assertRedirect(route('psb.index'));

        $this->actingAs($this->admin)
            ->get(route('ppdb.show', $this->legacyPpdbCard->id))
            ->assertRedirect(route('psb.index', ['school_id' => $this->maSchool->id]));
    }

    public function test_dedicated_detail_routes_redirect_to_psb_with_expand_param(): void
    {
        $expected = route('psb.index', [
            'search' => $this->syncedRegistration->registration_code,
            'expand' => $this->syncedRegistration->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('psb.show', $this->syncedRegistration->id))
            ->assertRedirect($expected);

        $this->actingAs($this->admin)
            ->get(route('ppdb-registration.show', $this->syncedRegistration->id))
            ->assertRedirect($expected);
    }

    public function test_psb_index_renders_expandable_detail_panel_and_supports_school_id_filter(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('psb.index', [
                'school_id' => $this->maSchool->id,
                'expand' => $this->syncedRegistration->id,
            ]));

        $response->assertStatus(200)
            ->assertSee('REG-2026-MRJ7F')
            ->assertSee('SISWANTO SENOPATI')
            ->assertSee('detail-' . $this->syncedRegistration->id)
            ->assertSee('Anak ke-2')
            ->assertSee('165 cm')
            ->assertSee('52 kg')
            ->assertSee('Bapak Siswanto')
            ->assertSee('Ibu Siswanto')
            ->assertSee('https://wa.me/6281225129109');
    }
}
