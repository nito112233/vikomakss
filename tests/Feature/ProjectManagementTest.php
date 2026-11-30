<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_inserting_at_an_occupied_position_shifts_every_later_project(): void
    {
        $projects = Project::factory()->count(5)->create();
        $inserted = Project::factory()->create(['sort_order' => 2]);
        $this->assertProjectOrder([$projects[0], $projects[1], $inserted, $projects[2], $projects[3], $projects[4]]);
    }

    public function test_blank_and_oversized_positions_append_to_the_end(): void
    {
        $first = Project::factory()->create();
        $oversized = Project::factory()->create(['sort_order' => 100]);
        $blank = Project::factory()->create(['sort_order' => null]);
        $this->assertProjectOrder([$first, $oversized, $blank]);
    }

    public function test_editing_order_in_both_directions_shifts_only_intervening_projects(): void
    {
        $p = Project::factory()->count(5)->create();
        $p[4]->update(['sort_order' => 1]);
        $this->assertProjectOrder([$p[0], $p[4], $p[1], $p[2], $p[3]]);
        $p[4]->update(['sort_order' => 3]);
        $this->assertProjectOrder([$p[0], $p[1], $p[2], $p[4], $p[3]]);
        $p[0]->update(['sort_order' => 100]);
        $this->assertProjectOrder([$p[1], $p[2], $p[4], $p[3], $p[0]]);
    }

    public function test_content_edits_from_a_stale_model_preserve_current_order(): void
    {
        $original = Project::factory()->create();
        $inserted = Project::factory()->create(['sort_order' => 0]);
        $original->update(['summary' => null]);
        $this->assertProjectOrder([$inserted, $original]);
    }

    public function test_arrow_moves_swap_neighbors_and_stop_at_boundaries(): void
    {
        $p = Project::factory()->count(3)->create();
        $p[1]->moveBy(-1);
        $this->assertProjectOrder([$p[1], $p[0], $p[2]]);
        $p[1]->moveBy(-1);
        $this->assertProjectOrder([$p[1], $p[0], $p[2]]);
        $p[1]->moveBy(1);
        $this->assertProjectOrder([$p[0], $p[1], $p[2]]);
        $p[2]->moveBy(1);
        $this->assertProjectOrder([$p[0], $p[1], $p[2]]);
    }

    public function test_only_title_slug_image_and_location_are_needed_to_store_a_project(): void
    {
        $project = Project::query()->create([
            'slug' => 'minimal-project', 'title' => ['lv' => 'Projekts', 'en' => 'Project'],
            'image' => 'images/legacy/saeima.jpg', 'location' => ['lv' => 'Rīga, Latvija', 'en' => 'Riga, Latvia'],
        ])->fresh();
        $this->assertNull($project->summary);
        $this->assertNull($project->description);
        $this->assertNull($project->services);
        $this->assertNull($project->published_at);
        $this->assertFalse($project->is_featured);
        $this->assertSame(0, $project->sort_order);
    }

    public function test_fourth_featured_project_is_rejected_without_changing_order(): void
    {
        $projects = Project::factory()->featured()->count(3)->create();
        try {
            Project::factory()->featured()->create(['sort_order' => 0]);
            $this->fail('A fourth featured project must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('is_featured', $exception->errors());
        }
        $this->assertDatabaseCount('projects', 3);
        $this->assertProjectOrder($projects->all());
    }

    public function test_existing_featured_project_can_be_unchecked_and_replaced(): void
    {
        $featured = Project::factory()->featured()->count(3)->create();
        $replacement = Project::factory()->create();
        try {
            $replacement->update(['is_featured' => true]);
            $this->fail('An existing fourth project must not become featured.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('is_featured', $exception->errors());
        }
        $featured[0]->update(['is_featured' => false]);
        $replacement->refresh()->update(['is_featured' => true]);
        $this->assertSame(3, Project::query()->where('is_featured', true)->count());
        $this->assertFalse($featured[0]->fresh()->is_featured);
        $this->assertTrue($replacement->fresh()->is_featured);
    }

    /** @param array<int, Project> $projects */
    private function assertProjectOrder(array $projects): void
    {
        $ordered = Project::query()->orderBy('sort_order')->get();
        $this->assertSame(array_map(fn (Project $project): int => $project->id, $projects), $ordered->modelKeys());
        $this->assertSame(range(0, count($projects) - 1), $ordered->pluck('sort_order')->all());
    }
}
