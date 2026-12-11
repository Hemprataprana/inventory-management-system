<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
   public function up(): void
{
    Schema::create('stock_requests', function (Blueprint $table) {
        $table->id();
        $table->string('reference_no', 30)->nullable()->unique();
        $table->foreignId('store_id')->constrained()->restrictOnDelete();
        $table->enum('status', ['pending', 'approved', 'partially_approved', 'rejected', 'fulfilled', 'cancelled'])
              ->default('pending');
        $table->enum('urgency', ['low', 'normal', 'high'])->default('normal');
        $table->text('note')->nullable();                 // written by the store
        $table->string('admin_note')->nullable();         // answer from the admin
        $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('reviewed_at')->nullable();
        $table->foreignId('allocation_id')->nullable()->constrained('allocations')->nullOnDelete();
        $table->timestamps();

        $table->index(['store_id', 'status']);
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_requests');
    }
};
