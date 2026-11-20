<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bundle board + web: harga web ditentukan aplikasi partner,
     * disimpan sebagai komponen harga di campaign IklanKu.
     */
    public function up(): void
    {
        Schema::table('kampanye_iklans', function (Blueprint $table) {
            $table->string('channels')->default('board')->after('description');
            $table->decimal('board_price', 12, 2)->default(0)->after('total_price');
            $table->decimal('web_price', 12, 2)->default(0)->after('board_price');
            $table->string('partner_ref')->nullable()->after('web_price');
        });
    }

    public function down(): void
    {
        Schema::table('kampanye_iklans', function (Blueprint $table) {
            $table->dropColumn(['channels', 'board_price', 'web_price', 'partner_ref']);
        });
    }
};
