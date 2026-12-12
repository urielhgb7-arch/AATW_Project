<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_activation_tokens', function (Blueprint $table) {
            $table->foreignId('guardian_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('guardian_activation_tokens')->exists()) {
            throw new RuntimeException('Des activations sont en attente ; suppression refusée.');
        }
        Schema::dropIfExists('guardian_activation_tokens');
    }
};
