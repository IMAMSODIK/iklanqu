<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partner_webhook_deliveries')) {
            return;
        }

        Schema::create('partner_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->uuid('event_id')->unique();
            $table->string('event', 60);
            $table->json('payload');
            $table->integer('attempts')->default(0);
            $table->integer('last_status')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['partner_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_webhook_deliveries');
    }
};
