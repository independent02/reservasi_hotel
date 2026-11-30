<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservations', 'payment_gateway')) {
                $table->string('payment_gateway', 16)->default('manual')->after('payment_status');
            }
            if (! Schema::hasColumn('reservations', 'snap_token')) {
                $table->text('snap_token')->nullable()->after('payment_gateway');
            }
            if (! Schema::hasColumn('reservations', 'midtrans_order_id')) {
                $table->string('midtrans_order_id', 64)->nullable()->unique()->after('snap_token');
            }
            if (! Schema::hasColumn('reservations', 'payment_type')) {
                $table->string('payment_type', 32)->nullable()->after('midtrans_order_id');
            }
            if (! Schema::hasColumn('reservations', 'transaction_status')) {
                $table->string('transaction_status', 32)->nullable()->after('payment_type');
            }
            if (! Schema::hasIndex('reservations', 'reservations_payment_gateway_transaction_status_index')) {
                $table->index(['payment_gateway', 'transaction_status']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            if (Schema::hasIndex('reservations', 'reservations_payment_gateway_transaction_status_index')) {
                $table->dropIndex(['payment_gateway', 'transaction_status']);
            }
            if (Schema::hasColumn('reservations', 'transaction_status')) {
                $table->dropColumn('transaction_status');
            }
            if (Schema::hasColumn('reservations', 'payment_type')) {
                $table->dropColumn('payment_type');
            }
            if (Schema::hasColumn('reservations', 'midtrans_order_id')) {
                $table->dropUnique(['midtrans_order_id']);
                $table->dropColumn('midtrans_order_id');
            }
            if (Schema::hasColumn('reservations', 'snap_token')) {
                $table->dropColumn('snap_token');
            }
            if (Schema::hasColumn('reservations', 'payment_gateway')) {
                $table->dropColumn('payment_gateway');
            }
        });
    }
};
