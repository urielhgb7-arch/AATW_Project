<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->string('template_key');
            $table->string('channel');
            $table->string('status');
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['guardian_id', 'sent_at']);
            $table->index('template_key');

            // Pas de clé étrangère sur template_key : un log doit survivre à la modification d'un gabarit.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
