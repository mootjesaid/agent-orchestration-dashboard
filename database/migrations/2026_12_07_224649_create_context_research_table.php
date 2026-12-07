<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('context_research', function (Blueprint $table): void {
            $table->id();
            $table->string('digest', 64)->unique();
            $table->string('lookup_key', 64);
            $table->unsignedBigInteger('checked_at');
            $table->text('evidence');
            $table->index(['lookup_key', 'checked_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('context_research');
    }
};
