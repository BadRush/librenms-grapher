<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grapher_dashboards')) {
            return;
        }

        Schema::table('grapher_dashboards', static function (Blueprint $table): void {
            if (! Schema::hasColumn('grapher_dashboards', 'color_palette')) {
                $table->string('color_palette', 32)->default('sage-slate')->after('theme');
            }
            if (! Schema::hasColumn('grapher_dashboards', 'custom_in_color')) {
                $table->string('custom_in_color', 16)->nullable()->after('color_palette');
            }
            if (! Schema::hasColumn('grapher_dashboards', 'custom_out_color')) {
                $table->string('custom_out_color', 16)->nullable()->after('custom_in_color');
            }
            if (! Schema::hasColumn('grapher_dashboards', 'graph_style')) {
                $table->string('graph_style', 24)->default('gradient')->after('custom_out_color');
            }
            if (! Schema::hasColumn('grapher_dashboards', 'curve_mode')) {
                $table->string('curve_mode', 16)->default('smooth')->after('graph_style');
            }
            if (! Schema::hasColumn('grapher_dashboards', 'line_width')) {
                $table->string('line_width', 16)->default('normal')->after('curve_mode');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('grapher_dashboards')) {
            return;
        }

        Schema::table('grapher_dashboards', static function (Blueprint $table): void {
            foreach (['line_width', 'curve_mode', 'graph_style', 'custom_out_color', 'custom_in_color', 'color_palette'] as $col) {
                if (Schema::hasColumn('grapher_dashboards', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
