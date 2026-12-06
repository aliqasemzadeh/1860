<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('payment_fee_percent', 8, 2)->nullable()->after('payment_ip');
            $table->decimal('payment_fee_amount', 12, 2)->nullable()->after('payment_fee_percent');
            $table->decimal('payment_payable_amount', 12, 2)->nullable()->after('payment_fee_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'payment_fee_percent',
                'payment_fee_amount',
                'payment_payable_amount',
            ]);
        });
    }
};
