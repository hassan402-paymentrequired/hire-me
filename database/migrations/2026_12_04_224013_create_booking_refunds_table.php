<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_refunds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('booking_payment_id')->constrained('booking_payments')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('pending')->index(); // pending, processing, processed, failed, needs_review
            $table->string('reason')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('failure_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_refunds');
    }
};
