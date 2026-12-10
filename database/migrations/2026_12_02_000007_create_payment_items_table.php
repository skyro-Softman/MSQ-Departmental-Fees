<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments');
            $table->foreignId('fee_id')->constrained('fees');
            $table->foreignId('body_id')->constrained('bodies');
            $table->unsignedInteger('amount_kobo');          // snapshot of the fee at checkout
            // "student-fee-session", set only when the payment succeeds. UNIQUE, so the
            // database rejects a second successful payment of the same fee. MySQL allows
            // many NULLs in a unique column, so pending and failed attempts are unlimited.
            $table->string('paid_key', 60)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_items');
    }
};
