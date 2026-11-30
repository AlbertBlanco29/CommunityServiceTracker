<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Week 15 fix D-04: keep the coordinator's rejection reason in its own
 * column instead of appending it to the student's description.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_hours', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable()->after('approval_status');
        });
    }

    public function down(): void
    {
        Schema::table('service_hours', function (Blueprint $table) {
            $table->dropColumn('rejection_reason');
        });
    }
};
