@extends('layouts.site')
@section('title', __('site.meta.projects'))
@section('content')
<section class="page-intro section-shell"><h1>{{ __('site.projects.title') }}</h1><div class="intro-bottom"><p class="body-lead">{{ __('site.projects.intro') }}</p>{{-- <span class="intro-number">{{ __('site.projects.archive') }}</span> --}}</div><x-airflow class="intro-flow" /></section>
<section class="portfolio-section section-shell">
    <div class="portfolio-toolbar"><span class="portfolio-count">{{ str_pad($projects->count(), 2, '0', STR_PAD_LEFT) }} <span>{{ __($projects->count() === 1 ? 'site.projects.count_single' : 'site.projects.count') }}</span></span></div>
    <div class="project-grid portfolio-grid" id="project-list" data-project-list>
        @forelse($projects as $project)
            <x-project-card :project="$project" :hidden="$loop->index >= 9" />
        @empty
            <p class="empty-state">{{ __('site.projects.empty') }}</p>
        @endforelse
    </div>
    @if($projects->count() > 9)
        <div class="project-load-more" data-project-load-controls>
            <button class="button button-primary" type="button" data-project-load-more aria-controls="project-list">{{ __('site.projects.show_more') }}</button>
        </div>
        <p class="sr-only" role="status" data-project-load-status data-progress-label="{{ __('site.projects.visible_count') }}"></p>
        <noscript><style>#project-list .project-card[hidden] { display: block; } .project-load-more { display: none; }</style></noscript>
    @endif
</section>
@endsection
