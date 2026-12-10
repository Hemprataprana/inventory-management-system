<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'store'])->default('store')->after('password');
            $table->enum('status', ['pending', 'approved', 'rejected', 'blocked'])->default('pending')->after('role');
            $table->string('phone', 20)->nullable()->after('status');
            $table->foreignId('store_id')->nullable()->after('phone')->constrained()->nullOnDelete();
            $table->string('rejection_reason')->nullable()->after('store_id');
            $table->timestamp('approved_at')->nullable()->after('rejection_reason');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['store_id']);
            $table->dropForeign(['approved_by']);
            $table->dropColumn(['role', 'status', 'phone', 'store_id', 'rejection_reason', 'approved_at', 'approved_by']);
        });
    }
};
