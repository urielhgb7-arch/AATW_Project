<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// US-16 : frais généraux facultatifs choisis à l'inscription (cantine, transport…).
// Le choix est conservé ici entre la création de l'inscription et sa confirmation,
// moment où il devient des lignes de frais (student_fees).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_optional_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['enrollment_id', 'fee_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_optional_fees');
    }
};
