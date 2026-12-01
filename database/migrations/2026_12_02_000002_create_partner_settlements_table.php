<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partner_settlements')) {
            return;
        }

        Schema::create('partner_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('periode', 7);
            $table->decimal('total_board_price', 15, 2)->default(0);
            $table->decimal('total_web_price', 15, 2)->default(0);
            $table->integer('jumlah_iklan')->default(0);
            $table->enum('status', ['terbuka', 'ditagih', 'menunggu_verifikasi_bayar', 'dibayar', 'dibatalkan'])->default('terbuka');
            $table->string('invoice_number', 50)->nullable()->unique();
            $table->date('tanggal_tagih')->nullable();
            $table->date('jatuh_tempo')->nullable();
            $table->date('tanggal_tagih_dummy_skip')->nullable();
            $table->timestamp('dikirim_at')->nullable();
            $table->integer('reminder_count')->default(0);
            $table->string('bukti_bayar_url', 255)->nullable();
            $table->date('transfer_at')->nullable();
            $table->string('bank_pengirim', 100)->nullable();
            $table->decimal('nominal_bayar', 15, 2)->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dibayar_at')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
            $table->unique(['partner_id', 'periode']);
            $table->index(['status', 'jatuh_tempo']);
        });

        if (Schema::hasColumn('partner_settlements', 'tanggal_tagih_dummy_skip')) {
            Schema::table('partner_settlements', function (Blueprint $table) {
                $table->dropColumn('tanggal_tagih_dummy_skip');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_settlements');
    }
};
