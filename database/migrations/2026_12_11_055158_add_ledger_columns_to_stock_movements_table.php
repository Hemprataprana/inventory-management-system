<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->enum('direction', ['in', 'out'])->default('in')->after('type');
            $table->unsignedInteger('balance_after')->default(0)->after('quantity');
            $table->string('supplier')->nullable()->after('balance_after');
            $table->string('batch_no', 50)->nullable()->after('supplier');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn(['direction', 'balance_after', 'supplier', 'batch_no']);
        });
    }
};