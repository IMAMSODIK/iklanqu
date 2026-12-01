<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'channel')) {
                $table->string('channel', 20)->default('midtrans')->after('status');
            }
            if (! Schema::hasColumn('payments', 'partner_id')) {
                $table->foreignId('partner_id')->nullable()->after('channel')->constrained('partners')->nullOnDelete();
            }
            if (! Schema::hasColumn('payments', 'partner_payment_ref')) {
                $table->string('partner_payment_ref', 255)->nullable()->after('partner_id');
            }
            if (! Schema::hasColumn('payments', 'partner_proof_url')) {
                $table->string('partner_proof_url', 255)->nullable()->after('partner_payment_ref');
            }
            if (! Schema::hasColumn('payments', 'partner_note')) {
                $table->string('partner_note', 255)->nullable()->after('partner_proof_url');
            }
        });

        try {
            Schema::table('payments', function (Blueprint $table) {
                $table->index(['partner_id', 'partner_payment_ref'], 'payments_partner_ref_index');
            });
        } catch (\Throwable $e) {
        }
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            try {
                $table->dropIndex('payments_partner_ref_index');
            } catch (\Throwable $e) {
            }
        });

        Schema::table('payments', function (Blueprint $table) {
            foreach (['partner_note', 'partner_proof_url', 'partner_payment_ref', 'partner_id', 'channel'] as $column) {
                if (Schema::hasColumn('payments', $column)) {
                    try {
                        $table->dropColumn($column);
                    } catch (\Throwable $e) {
                    }
                }
            }
        });
    }
};
