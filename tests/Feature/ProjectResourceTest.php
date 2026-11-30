<?php

namespace Tests\Feature;

use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
        Storage::fake('public');
    }

    public function test_list_uses_manual_order_and_filter_switches_to_publication_date(): void
    {
        $first = Project::factory()->create(['published_at' => now()->subDays(3)]);
        $second = Project::factory()->create(['published_at' => now()->subDay()]);
        $draft = Project::factory()->draft()->create();
        Livewire::test(ListProjects::class)->assertOk()
            ->assertCanSeeTableRecords([$first, $second, $draft], inOrder: true)
            ->filterTable('publication_order')
            ->assertCanSeeTableRecords([$second, $first, $draft], inOrder: true)
            ->removeTableFilter('publication_order')
            ->assertCanSeeTableRecords([$first, $second, $draft], inOrder: true);
    }

    public function test_create_saves_translations_services_upload_and_optional_empty_fields(): void
    {
        Livewire::test(CreateProject::class)
            ->fillForm($this->formData() + ['services' => ['ventilation', 'design']])
            ->call('create')->assertHasNoFormErrors()->assertRedirect(ProjectResource::getUrl('index'));
        $project = Project::query()->sole();
        $this->assertSame(['lv' => 'Testa projekts', 'en' => 'Test project'], $project->title);
        $this->assertSame(['lv' => 'Rīga, Latvija', 'en' => 'Riga, Latvia'], $project->location);
        $this->assertSame(['ventilation', 'design'], $project->services);
        $this->assertNull($project->published_at);
        $this->assertNull($project->area);
        $this->assertSame(0, $project->sort_order);
        Storage::disk('public')->assertExists($project->image);
        $this->assertStringStartsWith('projects/', $project->image);
    }

    public function test_minimal_form_can_be_saved_without_optional_fields(): void
    {
        Livewire::test(CreateProject::class)->fillForm($this->formData())->call('create')->assertHasNoFormErrors();
        $project = Project::query()->sole();
        $this->assertEmpty($project->services);
        $this->assertSame('', $project->translation('summary'));
        $this->assertSame('', $project->translation('description'));
        $this->assertNull($project->source_url);
    }

    public function test_edit_expands_location_keeps_image_and_reorders(): void
    {
        $first = Project::factory()->create();
        $project = Project::factory()->create(['location' => [
            'lv' => 'Acone, Salaspils novads, Latvija', 'en' => 'Acone, Salaspils Municipality, Latvia',
        ]]);
        Livewire::test(EditProject::class, ['record' => $project->id])
            ->assertFormSet([
                'location.lv.city' => 'Acone, Salaspils novads', 'location.lv.country' => 'Latvija',
                'location.en.city' => 'Acone, Salaspils Municipality', 'location.en.country' => 'Latvia',
            ])->fillForm([
                'location.lv.city' => 'Liepāja', 'location.en.city' => 'Liepaja',
                'summary.lv' => 'Īss apraksts', 'summary.en' => 'Short summary',
                'description.lv' => 'Apraksts', 'description.en' => 'Description', 'sort_order' => 0,
            ])->call('save')->assertHasNoFormErrors();
        $project->refresh();
        $this->assertSame(['lv' => 'Liepāja, Latvija', 'en' => 'Liepaja, Latvia'], $project->location);
        $this->assertSame('images/legacy/saeima.jpg', $project->image);
        $this->assertSame(0, $project->sort_order);
        $this->assertSame(1, $first->fresh()->sort_order);
    }

    public function test_required_fields_and_unique_slug_are_validated(): void
    {
        Livewire::test(CreateProject::class)->fillForm(['slug' => null, 'title.lv' => null, 'title.en' => null])
            ->call('create')->assertHasFormErrors([
                'slug' => 'required', 'title.lv' => 'required', 'title.en' => 'required', 'image' => 'required',
                'location.lv.city' => 'required', 'location.lv.country' => 'required',
                'location.en.city' => 'required', 'location.en.country' => 'required',
            ]);
        Project::factory()->create(['slug' => 'test-project']);
        Livewire::test(CreateProject::class)->fillForm($this->formData())->call('create')->assertHasFormErrors(['slug' => 'unique']);
    }

    public function test_featured_limit_disables_create_and_nonfeatured_edit_but_allows_unchecking(): void
    {
        $featured = Project::factory()->featured()->count(3)->create();
        $other = Project::factory()->create();
        Livewire::test(CreateProject::class)->assertFormFieldIsDisabled('is_featured');
        Livewire::test(EditProject::class, ['record' => $other->id])->assertFormFieldIsDisabled('is_featured');
        Livewire::test(EditProject::class, ['record' => $featured[0]->id])->assertFormFieldIsEnabled('is_featured')
            ->fillForm(['is_featured' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($featured[0]->fresh()->is_featured);
        Livewire::test(CreateProject::class)->assertFormFieldIsEnabled('is_featured');
    }

    public function test_form_opened_before_last_featured_slot_is_taken_cannot_exceed_limit(): void
    {
        Project::factory()->featured()->count(2)->create();
        $form = Livewire::test(CreateProject::class)->fillForm($this->formData() + ['is_featured' => true]);
        Project::factory()->featured()->create();
        $form->call('create');
        $this->assertSame(3, Project::query()->where('is_featured', true)->count());
    }

    public function test_row_arrows_reorder_records_and_disable_at_boundaries(): void
    {
        $projects = Project::factory()->count(3)->create();
        Livewire::test(ListProjects::class)
            ->assertTableActionDisabled('move_up', $projects[0])->assertTableActionDisabled('move_down', $projects[2])
            ->callTableAction('move_up', $projects[1])
            ->assertCanSeeTableRecords([$projects[1], $projects[0], $projects[2]], inOrder: true)
            ->callTableAction('move_down', $projects[1])->assertCanSeeTableRecords($projects, inOrder: true);
    }

    public function test_existing_record_can_replace_its_image_with_a_new_upload(): void
    {
        $project = Project::factory()->create();
        Livewire::test(EditProject::class, ['record' => $project->id])
            ->set('data.image', [])
            ->fillForm(['image' => UploadedFile::fake()->image('replacement.png')])
            ->call('save')->assertHasNoFormErrors();

        $this->assertStringStartsWith('projects/', $project->fresh()->image);
        Storage::disk('public')->assertExists($project->fresh()->image);
    }

    public function test_create_cannot_reference_an_existing_file_path_instead_of_uploading(): void
    {
        Livewire::test(CreateProject::class)
            ->fillForm(array_replace($this->formData(), ['image' => ['tampered' => 'images/legacy/saeima.jpg']]))
            ->call('create')->assertHasFormErrors(['image']);

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_ordinary_users_cannot_access_project_admin_pages(): void
    {
        $project = Project::factory()->create();
        $this->actingAs(User::factory()->create());
        foreach (['index' => [], 'create' => [], 'edit' => ['record' => $project]] as $page => $parameters) {
            $this->get(ProjectResource::getUrl($page, $parameters))->assertForbidden();
        }
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        return [
            'slug' => 'test-project', 'title.lv' => 'Testa projekts', 'title.en' => 'Test project',
            'location.lv.city' => 'Rīga', 'location.lv.country' => 'Latvija',
            'location.en.city' => 'Riga', 'location.en.country' => 'Latvia',
            'image' => UploadedFile::fake()->image('project.jpg'),
        ];
    }
}
