<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grapher_dashboards', static function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 160);
            $table->unsignedTinyInteger('layout_cols')->default(3);
            $table->string('default_timeframe', 16)->default('3h');
            $table->unsignedInteger('refresh_seconds')->default(60);
            $table->string('theme', 16)->default('dark');
            $table->boolean('carousel_enabled')->default(false);
            $table->unsignedInteger('carousel_interval_seconds')->default(60);
            $table->boolean('tv_token_enabled')->default(false);
            $table->string('tv_token_hash', 64)->nullable();
            $table->json('scales_json')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('grapher_panels', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dashboard_id')
                ->constrained('grapher_dashboards')
                ->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedTinyInteger('col_span')->default(1);
            $table->string('title', 160);
            $table->string('panel_type', 24)->default('single');
            $table->string('overlay_metric', 16)->default('in');
            $table->json('port_ids_json');
            $table->string('capacity_source', 24)->default('ifSpeed');
            $table->double('capacity_bps')->nullable();
            $table->string('scale_name', 64)->default('Clean');
            $table->string('y_axis_mode', 16)->default('auto');
            $table->boolean('show_95th')->default(false);
            $table->timestamps();

            $table->index(['dashboard_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grapher_panels');
        Schema::dropIfExists('grapher_dashboards');
    }
};
