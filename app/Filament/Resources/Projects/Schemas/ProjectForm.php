<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Models\Project;
use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Project content')->schema([
                    Grid::make(2)->schema([
                        TextInput::make('title.lv')->label('Nosaukums (LV)')->required()->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                if (blank($get('slug'))) {
                                    $set('slug', Str::slug($state ?? ''));
                                }
                            }),
                        TextInput::make('title.en')->label('Title (EN)')->required()->maxLength(255),
                    ]),
                    Grid::make(2)->schema([
                        Textarea::make('summary.lv')->label('Īss apraksts (LV)')->rows(3)->maxLength(1000),
                        Textarea::make('summary.en')->label('Summary (EN)')->rows(3)->maxLength(1000),
                    ]),
                    Grid::make(2)->schema([
                        Textarea::make('description.lv')->label('Apraksts (LV)')->rows(6)->maxLength(10000),
                        Textarea::make('description.en')->label('Description (EN)')->rows(6)->maxLength(10000),
                    ]),
                    Grid::make(4)->schema([
                        TextInput::make('location.lv.city')->label('Pilsēta (LV)')->required()->maxLength(255),
                        TextInput::make('location.lv.country')->label('Valsts (LV)')->required()->maxLength(255),
                        TextInput::make('location.en.city')->label('City (EN)')->required()->maxLength(255),
                        TextInput::make('location.en.country')->label('Country (EN)')->required()->maxLength(255),
                    ]),
                ]),
                Section::make('Image and services')->schema([
                    FileUpload::make('image')->label('Project image')->image()
                        ->disk('public')->directory('projects')->visibility('public')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(2048)->required()->imagePreviewHeight('220')
                        ->fetchFileInformation(false)->preventFilePathTampering()
                        ->getUploadedFileUsing(function (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                            if (str_starts_with($file, 'images/') && ! str_contains($file, '..') && File::isFile(public_path($file))) {
                                return [
                                    'name' => basename($file),
                                    'size' => File::size(public_path($file)),
                                    'type' => File::mimeType(public_path($file)),
                                    'url' => asset($file),
                                ];
                            }

                            return $component->getUploadedFile($file, $storedFileNames);
                        })
                        ->helperText('JPG, PNG or WebP, up to 2 MB. Keep the existing image or upload a replacement.'),
                    CheckboxList::make('services')->label('Services')->columns(2)
                        ->options(collect(__('site.services.items', [], 'lv'))->mapWithKeys(fn (array $service, string $key): array => [$key => $service['name']])->all())
                        ->helperText('Select any services that apply. This can be left blank.'),
                ]),
                Section::make('Publication and order')->schema([
                    Grid::make(2)->schema([
                        TextInput::make('slug')->required()->maxLength(255)->unique(ignoreRecord: true)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->helperText('Unique identifier using lowercase letters, numbers and hyphens.'),
                        TextInput::make('sort_order')->label('Sort order')->integer()->minValue(0)
                            ->placeholder('Append to the end')
                            ->helperText('Starts at 0. Blank or a position beyond the last project appends it. Other projects shift automatically.'),
                        DateTimePicker::make('published_at')->label('Published at')->seconds(false)
                            ->helperText('Blank means draft. A future date schedules publication.'),
                        Checkbox::make('is_featured')->label('Featured on homepage')->default(false)
                            ->disabled(fn (?Project $record): bool => ! ($record?->is_featured ?? false) && self::featuredCount($record) >= Project::MAX_FEATURED)
                            ->helperText(fn (?Project $record): string => self::featuredCount($record) >= Project::MAX_FEATURED
                                ? 'Three projects are already featured. Uncheck one of them before featuring this project.'
                                : 'Up to three projects can be featured. You can always uncheck an existing featured project.')
                            ->rules([fn (?Project $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if ($value && self::featuredCount($record) >= Project::MAX_FEATURED) {
                                    $fail('Only three projects can be featured. Uncheck another featured project first.');
                                }
                            }]),
                    ]),
                ]),
                Section::make('Technical details (optional)')->schema([
                    Grid::make(3)->schema([
                        TextInput::make('area')->label('Floor area')->integer()->minValue(0)->suffix('m²'),
                        TextInput::make('airflow')->label('Airflow')->numeric()->minValue(0)->step(0.01)->suffix('m³/s'),
                        TextInput::make('cooling')->label('Cooling capacity')->integer()->minValue(0)->suffix('kW'),
                    ]),
                    TextInput::make('source_url')->label('Source URL')->url()->maxLength(255),
                ])->collapsible(),
            ]);
    }

    private static function featuredCount(?Project $record): int
    {
        return Project::query()->where('is_featured', true)
            ->when($record, fn (Builder $query): Builder => $query->whereKeyNot($record->getKey()))->count();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function expandLocation(array $data): array
    {
        foreach (['lv', 'en'] as $locale) {
            $location = $data['location'][$locale] ?? '';
            $separator = strrpos($location, ',');
            $data['location'][$locale] = [
                'city' => trim($separator === false ? $location : substr($location, 0, $separator)),
                'country' => $separator === false ? '' : trim(substr($location, $separator + 1)),
            ];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function compactLocation(array $data): array
    {
        foreach (['lv', 'en'] as $locale) {
            $data['location'][$locale] = trim($data['location'][$locale]['city']).', '.trim($data['location'][$locale]['country']);
        }

        return $data;
    }
}
