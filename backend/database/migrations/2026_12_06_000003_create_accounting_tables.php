<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 40)->unique();
            $table->string('type', 20); // income | expense
            $table->string('category', 50);
            $table->string('source_type', 40)->nullable(); // order | work_order | manual
            $table->unsignedBigInteger('source_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('original_amount', 12, 2)->default(0);
            $table->decimal('place_share', 12, 2)->default(0);
            $table->decimal('maintenance_share', 12, 2)->default(0);
            $table->string('payment_method', 30)->default('cash');
            $table->date('transaction_date');
            $table->string('description');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'transaction_date']);
            $table->index(['category', 'transaction_date']);
            $table->unique(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
    }
};
