<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grapher_assets', static function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 24)->default('vendor');
            $table->string('original_name', 255);
            $table->string('disk_path', 255);
            $table->string('mime', 64);
            $table->string('sha256', 64)->unique();
            $table->unsignedInteger('width')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->unsignedInteger('size_bytes')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['kind', 'id']);
        });

        Schema::table('grapher_panels', static function (Blueprint $table): void {
            $table->foreignId('icon_asset_id')
                ->nullable()
                ->after('show_95th')
                ->constrained('grapher_assets')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('grapher_panels', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('icon_asset_id');
        });

        Schema::dropIfExists('grapher_assets');
    }
};
