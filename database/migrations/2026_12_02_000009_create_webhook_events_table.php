<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            // Paystack does not document a unique event id, so M4 builds this key
            // from the event type and the transaction id (for example "charge.success:123456").
            $table->string('gateway_event_id', 120)->unique();
            $table->string('event', 60);
            $table->string('reference', 64)->nullable()->index();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
