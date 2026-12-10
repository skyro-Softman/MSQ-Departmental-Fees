<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('reg_no', 30)->unique();
            $table->string('full_name', 150);
            $table->string('level', 10);
            // Normalised to 11 digits (08031234567). Required: it is the activation factor.
            $table->string('phone', 20);
            $table->string('email', 150)->nullable()->unique();
            $table->string('password')->nullable();        // NULL until activated
            $table->timestamp('activated_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
