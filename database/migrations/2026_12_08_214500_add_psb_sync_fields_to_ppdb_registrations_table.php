<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add PSB sync fields (child_order, height_cm, weight_kg, family_card_file, birth_certificate_file) idempotently.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ppdb_registrations')) {
            return;
        }

        Schema::table('ppdb_registrations', function (Blueprint $table) {
            if (!Schema::hasColumn('ppdb_registrations', 'child_order')) {
                $table->unsignedTinyInteger('child_order')->nullable()->after('gender');
            }
            if (!Schema::hasColumn('ppdb_registrations', 'height_cm')) {
                $table->unsignedSmallInteger('height_cm')->nullable()->after('child_order');
            }
            if (!Schema::hasColumn('ppdb_registrations', 'weight_kg')) {
                $table->unsignedSmallInteger('weight_kg')->nullable()->after('height_cm');
            }
            if (!Schema::hasColumn('ppdb_registrations', 'family_card_file')) {
                $table->string('family_card_file')->nullable()->after('kta');
            }
            if (!Schema::hasColumn('ppdb_registrations', 'birth_certificate_file')) {
                $table->string('birth_certificate_file')->nullable()->after('family_card_file');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('ppdb_registrations')) {
            return;
        }

        Schema::table('ppdb_registrations', function (Blueprint $table) {
            $cols = [];
            foreach (['child_order', 'height_cm', 'weight_kg', 'family_card_file', 'birth_certificate_file'] as $col) {
                if (Schema::hasColumn('ppdb_registrations', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
