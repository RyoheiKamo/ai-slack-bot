<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('openai_usage_logs', function (Blueprint $table) {
            $table->id();

            $table->string('model');

            $table->unsignedInteger('input_tokens')
                ->default(0);

            $table->unsignedInteger('output_tokens')
                ->default(0);

            $table->unsignedInteger('total_tokens')
                ->default(0);

            $table->timestampTz('requested_at');

            $table->timestamps();

            $table->index('requested_at');
            $table->index('model');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openai_usage_logs');
    }
};
