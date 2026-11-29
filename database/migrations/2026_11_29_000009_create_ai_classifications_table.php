<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_classifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('status', 30);
            $table->json('raw_response')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index('message_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_classifications');
    }
};
