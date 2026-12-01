<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservations', 'snap_payment_channel')) {
                $table->string('snap_payment_channel', 16)->nullable()->after('snap_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            if (Schema::hasColumn('reservations', 'snap_payment_channel')) {
                $table->dropColumn('snap_payment_channel');
            }
        });
    }
};
