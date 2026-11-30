@extends('layouts.site')
@section('title', __('site.meta.about'))
@section('content')
<section class="page-intro section-shell"><h1>{{ __('site.about.title') }}</h1><div class="intro-bottom"><p class="body-lead">{{ __('site.about.intro') }}</p>{{-- <span class="intro-number">EST. 1993</span> --}}</div><x-airflow class="intro-flow" /></section>
<section class="about-hero section-shell"><img src="{{ asset('images/stock/ventilation-detail.jpg') }}" alt="{{ __('site.common.technical_alt') }}" width="1500" height="1000" fetchpriority="high"><div class="about-hero-panel"><p class="overline">VIKOMAKSS</p><strong>1993<span>— {{ date('Y') }}</span></strong><p>{{ __('site.home.about_note') }}</p></div></section>
<section class="about-story section-shell section-space"><div><p class="overline">{{ __('site.about.story_label') }}</p><h2>{{ __('site.about.story_title') }}</h2></div><div><p class="body-lead">{{ __('site.about.story_p1') }}</p><p class="body-lead">{{ __('site.about.story_p2') }}</p><div class="about-facts">@foreach(__('site.about.facts') as $fact)<span><x-site-icon name="check" />{{ $fact }}</span>@endforeach</div></div></section>
<section class="manifesto"><div class="section-shell"><p>{{ __('site.about.statement') }}</p><x-airflow /></div></section>
<section class="values-section section-shell section-space"><p class="overline">{{ __('site.about.values_label') }}</p><h2>{{ __('site.about.values_title') }}</h2><div class="values-grid">@foreach(__('site.about.values') as $value)<article><h3>{{ $value['name'] }}</h3><p>{{ $value['text'] }}</p></article>@endforeach</div></section>
@endsection
