<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kampanye_iklans', function (Blueprint $table) {
            if (! Schema::hasColumn('kampanye_iklans', 'source')) {
                $table->string('source', 20)->default('midtrans')->after('partner_ref');
            }
            if (! Schema::hasColumn('kampanye_iklans', 'partner_id')) {
                $table->foreignId('partner_id')->nullable()->after('source')->constrained('partners')->nullOnDelete();
            }
            if (! Schema::hasColumn('kampanye_iklans', 'partner_payment_ref')) {
                $table->string('partner_payment_ref', 255)->nullable()->after('partner_id');
            }
            if (! Schema::hasColumn('kampanye_iklans', 'partner_paid_at')) {
                $table->timestamp('partner_paid_at')->nullable()->after('partner_payment_ref');
            }
            if (! Schema::hasColumn('kampanye_iklans', 'partner_payload')) {
                $table->json('partner_payload')->nullable()->after('partner_paid_at');
            }
            if (! Schema::hasColumn('kampanye_iklans', 'partner_cancelled_at')) {
                $table->timestamp('partner_cancelled_at')->nullable()->after('partner_payload');
            }
            if (! Schema::hasColumn('kampanye_iklans', 'partner_cancel_reason')) {
                $table->string('partner_cancel_reason', 255)->nullable()->after('partner_cancelled_at');
            }
        });

        if (Schema::hasTable('kampanye_iklans')) {
            try {
                Schema::table('kampanye_iklans', function (Blueprint $table) {
                    $table->unique(['partner_id', 'partner_ref'], 'kampanye_partner_ref_unique');
                });
            } catch (\Throwable $e) {
            }
            try {
                Schema::table('kampanye_iklans', function (Blueprint $table) {
                    $table->index('partner_ref', 'kampanye_partner_ref_index');
                });
            } catch (\Throwable $e) {
            }
            try {
                Schema::table('kampanye_iklans', function (Blueprint $table) {
                    $table->index('partner_payment_ref', 'kampanye_partner_payref_index');
                });
            } catch (\Throwable $e) {
            }
        }
    }

    public function down(): void
    {
        Schema::table('kampanye_iklans', function (Blueprint $table) {
            try {
                $table->dropUnique('kampanye_partner_ref_unique');
            } catch (\Throwable $e) {
            }
            try {
                $table->dropIndex('kampanye_partner_ref_index');
            } catch (\Throwable $e) {
            }
            try {
                $table->dropIndex('kampanye_partner_payref_index');
            } catch (\Throwable $e) {
            }
        });

        Schema::table('kampanye_iklans', function (Blueprint $table) {
            $columns = [
                'source', 'partner_id', 'partner_payment_ref',
                'partner_paid_at', 'partner_payload',
                'partner_cancelled_at', 'partner_cancel_reason',
            ];
            foreach ($columns as $column) {
                if (Schema::hasColumn('kampanye_iklans', $column)) {
                    try {
                        $table->dropConstrainedForeignId('partner_id');
                        break;
                    } catch (\Throwable $e) {
                    }
                }
            }
        });

        Schema::table('kampanye_iklans', function (Blueprint $table) {
            foreach (['partner_cancel_reason', 'partner_cancelled_at', 'partner_payload', 'partner_paid_at', 'partner_payment_ref', 'partner_id', 'source'] as $column) {
                if (Schema::hasColumn('kampanye_iklans', $column)) {
                    try {
                        $table->dropColumn($column);
                    } catch (\Throwable $e) {
                    }
                }
            }
        });
    }
};
