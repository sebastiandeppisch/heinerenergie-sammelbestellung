<?php

declare(strict_types=1);

use App\Models\FormDefinitionToMapPoint;
use App\Models\FormField;
use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Statuses are the life cycle of the points of a category, e.g. "Geplant", "In Betrieb" and "Stillgelegt". Sub
 * categories without own statuses inherit them. Forms pick a status through the options of a select field.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_point_statuses', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignIdFor(MapPointCategory::class)->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('map_point_categories', function (Blueprint $table): void {
            $table->foreignId('default_status_id')->nullable()->constrained('map_point_statuses')->nullOnDelete();
        });

        Schema::table('map_points', function (Blueprint $table): void {
            $table->foreignIdFor(MapPointStatus::class)->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('form_definition_to_map_points', function (Blueprint $table): void {
            $table->foreignIdFor(FormField::class, 'status_field_id')->nullable()->constrained('form_fields');
        });

        Schema::create('form_definition_to_map_point_statuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(FormDefinitionToMapPoint::class)->constrained(indexName: 'fdtmp_statuses_mapping_foreign')->cascadeOnDelete();
            $table->string('option_value');
            $table->foreignIdFor(MapPointStatus::class)->constrained(indexName: 'fdtmp_statuses_status_foreign')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['form_definition_to_map_point_id', 'option_value'], 'fdtmp_statuses_option_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_definition_to_map_point_statuses');

        Schema::table('form_definition_to_map_points', function (Blueprint $table): void {
            $table->dropForeign(['status_field_id']);
            $table->dropColumn('status_field_id');
        });

        Schema::table('map_points', function (Blueprint $table): void {
            $table->dropForeign(['map_point_status_id']);
            $table->dropColumn('map_point_status_id');
        });

        Schema::table('map_point_categories', function (Blueprint $table): void {
            $table->dropForeign(['default_status_id']);
            $table->dropColumn('default_status_id');
        });

        Schema::dropIfExists('map_point_statuses');
    }
};
