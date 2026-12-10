<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bodies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();          // NACOS, SOT, JASE
            $table->string('name', 150);                   // receipt heading
            $table->string('receipt_prefix', 10);
            $table->text('address')->nullable();           // receipt heading block
            $table->string('gateway_subaccount', 60)->nullable(); // Paystack subaccount code
            $table->unsignedInteger('last_receipt_no')->default(0);
            $table->string('signatory_title', 60)->nullable();
            $table->string('signatory_name', 100)->nullable();
            $table->string('second_signatory_title', 60)->nullable();
            $table->string('second_signatory_name', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bodies');
    }
};
