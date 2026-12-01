<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partners')) {
            return;
        }

        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 50)->unique();
            $table->string('nama', 150);
            $table->string('email_kontak', 150)->nullable();
            $table->string('api_key_prefix', 16);
            $table->string('api_key_hash', 255);
            $table->text('hmac_secret_enc');
            $table->string('callback_url', 255)->nullable();
            $table->boolean('allow_declare_paid')->default(false);
            $table->json('allow_ip')->nullable();
            $table->decimal('daily_amount_limit', 15, 2)->nullable();
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
