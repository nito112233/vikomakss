<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->json('location_translations')->nullable();
            $table->json('summary')->nullable()->change();
            $table->json('description')->nullable()->change();
            $table->json('services')->nullable()->change();
        });

        $projects = DB::table('projects')->orderBy('sort_order')->orderBy('id')->get();

        foreach ($projects as $sortOrder => $project) {
            $location = match ($project->location) {
                'Rīga' => ['lv' => 'Rīga, Latvija', 'en' => 'Riga, Latvia'],
                'Bauska' => ['lv' => 'Bauska, Latvija', 'en' => 'Bauska, Latvia'],
                'Stokholma, Zviedrija' => ['lv' => 'Stokholma, Zviedrija', 'en' => 'Stockholm, Sweden'],
                'Acone, Salaspils novads' => ['lv' => 'Acone, Salaspils novads, Latvija', 'en' => 'Acone, Salaspils Municipality, Latvia'],
                default => ['lv' => $project->location, 'en' => $project->location],
            };

            DB::table('projects')->where('id', $project->id)->update([
                'location_translations' => json_encode($location, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'sort_order' => $sortOrder,
            ]);
        }

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropIndex('projects_category_index');
            $table->dropColumn(['location', 'category']);
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->renameColumn('location_translations', 'location');
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->json('location')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('legacy_location')->nullable();
            $table->string('category')->default('public')->index();
        });

        foreach (DB::table('projects')->get() as $project) {
            $location = json_decode($project->location, true, flags: JSON_THROW_ON_ERROR);

            DB::table('projects')->where('id', $project->id)->update([
                'legacy_location' => $location['lv'],
                'summary' => $project->summary ?? '{}',
                'description' => $project->description ?? '{}',
                'services' => $project->services ?? '[]',
            ]);
        }

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('location');
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->renameColumn('legacy_location', 'location');
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->string('location')->nullable(false)->change();
            $table->json('summary')->nullable(false)->change();
            $table->json('description')->nullable(false)->change();
            $table->json('services')->nullable(false)->change();
        });
    }
};
