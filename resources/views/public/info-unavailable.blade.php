@extends('layouts.public')
@section('title', $title)
@section('description', $crumb . ' — FedEx')

@section('content')
<style>.info-crumbbar{background:#f4f4f6;border-bottom:1px solid #e3e3e8;font-size:14px;padding:12px 0}.info-crumbbar .wrap{display:flex;gap:8px;align-items:center}.info-crumbbar a{color:#2f2f2f;text-decoration:none}.info-crumbbar .sep{color:#8a8b93}</style>
<nav class="info-crumbbar" aria-label="{{ app()->getLocale() === 'es' ? 'Ruta de navegación' : 'Breadcrumb' }}">
  <div class="wrap">
    <a href="/">{{ app()->getLocale() === 'es' ? 'Inicio' : 'Home' }}</a>
    <span class="sep" aria-hidden="true">›</span>
    <span aria-current="page">{{ $crumb }}</span>
  </div>
</nav>
<div class="card" style="margin-top:24px;padding:28px">
  <h1 class="page" style="margin-top:0">{{ app()->getLocale() === 'es' ? 'Esta página no está disponible aquí' : 'This page is not available here' }}</h1>
  <p>{{ app()->getLocale() === 'es'
      ? 'El contenido que buscas no forma parte de este portal. Nuestro equipo de atención puede ayudarte o puedes volver al inicio.'
      : 'The content you are looking for is not part of this portal. Our support team can help, or you can head back to the home page.' }}</p>
  <div class="actions" style="margin-top:14px">
    <a class="btn orange" href="/portal/support">{{ app()->getLocale() === 'es' ? 'Contactar soporte' : 'Contact support' }}</a>
    <a class="btn light" href="/">{{ app()->getLocale() === 'es' ? 'Ir al inicio' : 'Go to home' }}</a>
    @auth
      <a class="btn light" href="{{ auth()->user()->dashboardPath() }}">{{ app()->getLocale() === 'es' ? 'Mi panel' : 'My dashboard' }}</a>
    @endauth
  </div>
</div>
@endsection
