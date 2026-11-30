<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('slug')->searchable(),
                ImageColumn::make('image')->getStateUsing(fn (Project $record): string => $record->imageUrl())->width(80)->height(56),
                TextColumn::make('sort_order')->label('Sort order'),
                TextColumn::make('title.lv')->label('Nosaukums (LV)')->searchable()->wrap(),
                IconColumn::make('is_featured')->label('Featured')->boolean(),
                TextColumn::make('published_at')->label('Published at')->dateTime('d.m.Y H:i')->placeholder('Draft'),
            ])
            ->filters([
                Filter::make('publication_order')->label('Sort by publication date (newest first)')
                    ->baseQuery(fn (Builder $query): Builder => $query->orderByDesc('published_at')),
            ])
            ->recordActions([
                Action::make('move_up')->label('Up')->icon(Heroicon::ArrowUp)->iconButton()
                    ->tooltip('Move up in website order')
                    ->disabled(fn (Project $record): bool => $record->sort_order === 0)
                    ->action(function (Project $record): void {
                        $record->moveBy(-1);
                    }),
                Action::make('move_down')->label('Down')->icon(Heroicon::ArrowDown)->iconButton()
                    ->tooltip('Move down in website order')
                    ->disabled(fn (Project $record): bool => $record->sort_order >= Project::query()->max('sort_order'))
                    ->action(function (Project $record): void {
                        $record->moveBy(1);
                    }),
                EditAction::make(),
            ]);
    }
}
