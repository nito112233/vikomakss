<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Seeders\ProjectSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicWebsiteTest extends TestCase
{
    use RefreshDatabase;

    public static function publicPages(): array
    {
        return [
            'Latvian home' => ['/', 'lv', 'Labs gaiss.'],
            'Latvian services' => ['/pakalpojumi', 'lv', 'Labs klimats sākas ar labu risinājumu.'],
            'Latvian projects' => ['/projekti', 'lv', 'Ēkas mainās, kvalitāte paliek.'],
            'Latvian about' => ['/par-mums', 'lv', 'Inženierija ar atbildību.'],
            'Latvian contact' => ['/kontakti', 'lv', 'Laba sadarbība sākas ar sarunu.'],
            'English home' => ['/en', 'en', 'Better air.'],
            'English services' => ['/en/services', 'en', 'A better climate starts with the right solution.'],
            'English projects' => ['/en/projects', 'en', 'Buildings change, quality endures.'],
            'English about' => ['/en/about', 'en', 'Engineering with responsibility.'],
            'English contact' => ['/en/contact', 'en', 'Good partnerships start with a conversation.'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_render_in_the_requested_language(string $path, string $locale, string $heading): void
    {
        $this->get($path)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'">', false)
            ->assertSeeText($heading)
            ->assertDontSee('site.nav.');
    }

    public function test_homepage_only_displays_published_featured_projects(): void
    {
        $this->freezeTime();
        Project::factory()->featured()->create(['title' => ['lv' => 'Atlasītais projekts', 'en' => 'Featured project']]);
        Project::factory()->draft()->featured()->create(['title' => ['lv' => 'Melnraksts', 'en' => 'Draft']]);
        Project::factory()->create(['title' => ['lv' => 'Neatlasīts projekts', 'en' => 'Not featured']]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Atlasītais projekts')
            ->assertDontSee('Melnraksts')
            ->assertDontSee('Neatlasīts projekts');
    }

    public function test_portfolio_shows_all_published_projects_without_category_filters(): void
    {
        $this->freezeTime();
        Project::factory()->create(['title' => ['lv' => 'Viesnīcas projekts']]);
        Project::factory()->create(['title' => ['lv' => 'Biroja projekts']]);
        Project::factory()->draft()->create(['title' => ['lv' => 'Nepublicēts projekts']]);

        $this->get('/projekti?category=hospitality')
            ->assertOk()
            ->assertSee('Viesnīcas projekts')
            ->assertSee('Biroja projekts')
            ->assertDontSee('Nepublicēts projekts')
            ->assertDontSee('class="filter-nav"', false)
            ->assertDontSee('project-card-category');
    }

    public function test_project_modal_content_is_translated_and_has_the_correct_location(): void
    {
        $this->freezeTime();
        $project = Project::factory()->create([
            'slug' => 'sample-project',
            'title' => ['lv' => 'Projekta nosaukums', 'en' => 'Translated project name'],
            'description' => ['lv' => 'Projekta apraksts', 'en' => 'Translated project description'],
            'location' => ['lv' => 'Stokholma, Zviedrija', 'en' => 'Stockholm, Sweden'],
            'area' => 2390,
        ]);

        $this->get('/en/projects')
            ->assertOk()
            ->assertSee('Translated project name')
            ->assertSee('Translated project description')
            ->assertSee('Stockholm, Sweden')
            ->assertSee('2 390')
            ->assertSee('data-project-open="project-content-'.$project->id.'"', false)
            ->assertSee('aria-haspopup="dialog"', false)
            ->assertDontSee('/en/projects/sample-project')
            ->assertDontSee('Projekta nosaukums');
    }

    public static function projectBatchCounts(): array
    {
        return [
            'empty portfolio' => [0],
            'fewer than nine' => [8],
            'exactly nine' => [9],
            'one extra project' => [10],
            'partial final batch' => [19],
        ];
    }

    #[DataProvider('projectBatchCounts')]
    public function test_projects_start_with_nine_cards_and_only_offer_more_when_needed(int $count): void
    {
        Project::factory()->count($count)->create();
        Project::factory()->draft()->create(['title' => ['lv' => 'Nepublicēts projekts', 'en' => 'Unpublished project']]);

        foreach (['lv' => '/projekti', 'en' => '/en/projects'] as $locale => $path) {
            $response = $this->get($path)->assertOk()->assertDontSee('Nepublicēts projekts')->assertDontSee('Unpublished project');
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);

            $this->assertCount(min(9, $count), $xpath->query('//*[@id="project-list"]/article[not(@hidden)]'));
            $this->assertCount(max(0, $count - 9), $xpath->query('//*[@id="project-list"]/article[@hidden]'));
            $this->assertCount($count > 9 ? 1 : 0, $xpath->query('//button[@data-project-load-more]'));

            if ($count > 9) {
                $response->assertSeeText(__('site.projects.show_more', [], $locale));
            }
        }
    }

    public function test_projects_do_not_have_individual_pages(): void
    {
        Project::factory()->create(['slug' => 'sample-project']);

        $this->get('/projekti/sample-project')->assertNotFound();
        $this->get('/en/projects/sample-project')->assertNotFound();
    }

    public function test_optional_empty_content_and_a_custom_translated_location_render_correctly(): void
    {
        Project::factory()->create([
            'summary' => null, 'description' => null, 'services' => null,
            'location' => ['lv' => 'Cēsis, Latvija', 'en' => 'Cesis, Latvia'],
            'image' => 'projects/uploaded-photo.jpg',
        ]);

        $this->get('/en/projects')->assertOk()
            ->assertSee('Cesis, Latvia')->assertDontSee('Cēsis, Latvija')
            ->assertSee('/storage/projects/uploaded-photo.jpg')
            ->assertDontSee('project-dialog-scope');
        $this->get('/projekti')->assertOk()->assertSee('Cēsis, Latvija');
    }

    public function test_future_projects_are_not_public(): void
    {
        $this->freezeTime();
        $project = Project::factory()->featured()->create([
            'published_at' => now()->addDay(),
            'title' => ['lv' => 'Nākotnes projekts', 'en' => 'Future project'],
        ]);

        $this->get('/projekti')->assertOk()->assertDontSee('Nākotnes projekts');
    }

    public function test_obsolete_category_queries_are_ignored(): void
    {
        $this->get('/projekti?category=unknown')->assertOk();
        $this->get('/projekti?category[]=public')->assertOk();
    }

    public function test_project_seeder_can_be_run_again_without_duplicates(): void
    {
        $this->seed(ProjectSeeder::class);
        $this->seed(ProjectSeeder::class);

        $this->assertDatabaseCount('projects', 27);
    }

    public function test_archive_import_preserves_existing_project_edits(): void
    {
        $existing = Project::factory()->create([
            'slug' => 'national-library',
            'title' => ['lv' => 'Saglabāts nosaukums', 'en' => 'Preserved title'],
        ]);

        $this->seed(ProjectSeeder::class);

        $this->assertSame('Saglabāts nosaukums', $existing->fresh()->translation('title', 'lv'));
        $this->assertDatabaseCount('projects', 27);
        $this->assertDatabaseHas('projects', ['slug' => 'ministru-kabinets', 'cooling' => 55]);
    }
}
