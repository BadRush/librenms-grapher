<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grapher_tv_tokens', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('token_hash', 64)->unique();
            $table->json('dashboard_ids_json');
            $table->boolean('enabled')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grapher_tv_tokens');
    }
};
