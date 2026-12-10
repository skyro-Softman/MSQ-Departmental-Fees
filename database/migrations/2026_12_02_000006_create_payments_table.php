<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per checkout. The fees it covers are in payment_items.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('session_id')->constrained('academic_sessions');
            $table->string('reference', 64)->unique();
            $table->unsignedInteger('fee_amount_kobo');      // sum of items; what the bodies receive
            $table->unsignedInteger('gateway_charge_kobo');  // added at checkout
            $table->unsignedInteger('total_kobo');           // what the student is charged
            $table->enum('status', ['pending', 'successful', 'failed', 'abandoned'])->default('pending');
            // "student-session" while pending, NULL otherwise. UNIQUE, so a student
            // cannot hold two open checkouts for the same session.
            $table->string('pending_key', 40)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
