<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProjectMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_locations_and_content_survive_schema_change_and_rollback(): void
    {
        $migration = require database_path('migrations/2026_11_13_175624_update_projects_for_admin_management.php');
        $migration->down();
        $locations = [
            'Rīga' => ['lv' => 'Rīga, Latvija', 'en' => 'Riga, Latvia'],
            'Bauska' => ['lv' => 'Bauska, Latvija', 'en' => 'Bauska, Latvia'],
            'Stokholma, Zviedrija' => ['lv' => 'Stokholma, Zviedrija', 'en' => 'Stockholm, Sweden'],
            'Acone, Salaspils novads' => ['lv' => 'Acone, Salaspils novads, Latvija', 'en' => 'Acone, Salaspils Municipality, Latvia'],
        ];
        foreach (array_keys($locations) as $index => $location) {
            DB::table('projects')->insert([
                'slug' => 'legacy-'.$index, 'title' => '{"lv":"Saglabāts nosaukums","en":"Preserved title"}',
                'summary' => '{}', 'description' => '{}', 'image' => 'images/legacy/saeima.jpg',
                'category' => 'public', 'services' => '["ventilation"]', 'location' => $location, 'sort_order' => $index * 3,
            ]);
        }
        $migration->up();
        $this->assertFalse(Schema::hasColumn('projects', 'category'));
        $this->assertDatabaseCount('projects', 4);
        foreach (array_values($locations) as $index => $expected) {
            $project = DB::table('projects')->where('slug', 'legacy-'.$index)->first();
            $this->assertSame($expected, json_decode($project->location, true));
            $this->assertSame($index, $project->sort_order);
            $this->assertSame('images/legacy/saeima.jpg', $project->image);
            $this->assertSame(['ventilation'], json_decode($project->services, true));
            $this->assertSame('Saglabāts nosaukums', json_decode($project->title, true)['lv']);
        }
        DB::table('projects')->where('slug', 'legacy-0')->update(['summary' => null, 'description' => null, 'services' => null]);
        $migration->down();
        $this->assertTrue(Schema::hasColumn('projects', 'category'));
        $this->assertSame('Rīga, Latvija', DB::table('projects')->where('slug', 'legacy-0')->value('location'));
        $migration->up();
        $this->assertDatabaseCount('projects', 4);
    }
}
