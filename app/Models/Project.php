<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[Fillable(['slug', 'title', 'summary', 'description', 'image', 'services', 'location', 'area', 'airflow', 'cooling', 'is_featured', 'sort_order', 'published_at', 'source_url'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    public const MAX_FEATURED = 3;

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'summary' => 'array',
            'description' => 'array',
            'services' => 'array',
            'location' => 'array',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
            'published_at' => 'datetime',
            'area' => 'integer',
            'airflow' => 'float',
            'cooling' => 'integer',
        ];
    }

    public function translation(string $field, ?string $locale = null): string
    {
        $values = $this->getAttribute($field);

        return filled($values[$locale ?? app()->getLocale()] ?? null)
            ? $values[$locale ?? app()->getLocale()]
            : ($values['lv'] ?? '');
    }

    public function locationLabel(): string
    {
        return $this->translation('location');
    }

    public function imageUrl(): string
    {
        return asset(str_starts_with($this->image, 'images/') ? $this->image : 'storage/'.$this->image);
    }

    /** @param array<string, mixed> $options */
    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            $projects = static::query()->orderBy('id')->lockForUpdate()->get()->sortBy('sort_order')->values();
            $others = $projects->reject(fn (Project $project): bool => $project->getKey() === $this->getKey())->values();

            if ($this->is_featured && $others->where('is_featured', true)->count() >= self::MAX_FEATURED) {
                throw ValidationException::withMessages([
                    'is_featured' => 'Only three projects can be featured. Uncheck another featured project first.',
                ]);
            }

            $position = ! $this->exists || $this->isDirty('sort_order')
                ? ($this->sort_order ?? $others->count())
                : $projects->search(fn (Project $project): bool => $project->getKey() === $this->getKey());

            $this->sort_order = max(0, min((int) $position, $others->count()));

            if (! parent::save($options)) {
                return false;
            }

            $others->splice($this->sort_order, 0, [$this]);

            foreach ($others as $sortOrder => $project) {
                if ($project->sort_order !== $sortOrder) {
                    static::query()->whereKey($project->getKey())->update(['sort_order' => $sortOrder]);
                }
            }

            return true;
        });
    }

    public function moveBy(int $offset): void
    {
        DB::transaction(function () use ($offset): void {
            static::query()->orderBy('id')->lockForUpdate()->get(['id']);
            $this->refresh();
            $this->sort_order += $offset;
            $this->save();
        });
    }

    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }
}
