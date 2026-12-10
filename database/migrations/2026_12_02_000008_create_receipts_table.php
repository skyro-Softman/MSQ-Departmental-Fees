<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One receipt per payment item, so one checkout can produce up to three receipts.
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_item_id')->unique()->constrained('payment_items');
            $table->foreignId('body_id')->constrained('bodies');
            $table->unsignedInteger('receipt_no');
            $table->string('receipt_code', 20)->unique();    // NACOS-0132
            $table->char('verify_token', 32)->unique();
            $table->string('pdf_path')->nullable();
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->unique(['body_id', 'receipt_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
