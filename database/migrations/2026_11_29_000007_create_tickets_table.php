<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            // Um ticket por conversa (regra inicial; pode ser relaxada depois).
            $table->foreignId('conversation_id')->unique()->constrained()->cascadeOnDelete();
            // Nulo enquanto o ticket está na triagem manual.
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('operators')->nullOnDelete();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->string('status', 30)->default('pending_triage');
            $table->timestamps();

            $table->index(['department_id', 'status']);
            $table->index('operator_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
