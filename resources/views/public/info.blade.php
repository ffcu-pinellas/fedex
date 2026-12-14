@extends('layouts.public')
@section('title', $title)
@section('description', $crumb . ' — FedEx')

@push('styles')
@foreach($styles as $href)
<link rel="stylesheet" href="{{ $href }}">
@endforeach
@foreach($inlineStyles as $styleTag)
{!! $styleTag !!}
@endforeach
@endpush

@section('content')
<style>
  .info-crumbbar { background: #f4f4f6; border-bottom: 1px solid #e3e3e8; font-size: 14px; padding: 12px 0; }
  .info-crumbbar .wrap { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
  .info-crumbbar a { color: #2f2f2f; text-decoration: none; }
  .info-crumbbar a:hover { text-decoration: underline; }
  .info-crumbbar .sep { color: #8a8b93; }
  .info-page { padding: 8px 0 40px; overflow-wrap: anywhere; }
  .info-page img, .info-page video, .info-page iframe { max-width: 100%; height: auto; }
  .info-page table { display: block; max-width: 100%; overflow-x: auto; }
  .info-page .fxg-wrapper, .info-page .cc-aem-u-align--left\@medium-wide { max-width: 100%; }
  .info-page pre { overflow-x: auto; }
  @media (max-width: 767px) {
    .info-page { padding-bottom: 28px; }
    .info-page h1 { font-size: 30px; line-height: 1.2; }
    .info-page h2 { font-size: 24px; line-height: 1.25; }
  }
</style>

<nav class="info-crumbbar" aria-label="{{ app()->getLocale() === 'es' ? 'Ruta de navegación' : 'Breadcrumb' }}">
  <div class="wrap">
    <a href="/">{{ app()->getLocale() === 'es' ? 'Inicio' : 'Home' }}</a>
    <span class="sep" aria-hidden="true">›</span>
    <span aria-current="page">{{ $crumb }}</span>
  </div>
</nav>

<article class="info-page" data-info-source="{{ $sourcePath }}">
  {!! $content !!}
</article>
@endsection

