@extends('layout.mainlayout', ['activePage' => 'trains', 'title' => __('Care360 Trains')])
@section('css')
<style>
.c360-trains{max-width:1200px;margin:24px auto;padding:16px;color:#102c40}
.c360-trains header{background:#102c40;color:#fff;padding:clamp(24px,5vw,64px);border-radius:24px;line-height:1.6}
.c360-trains h1{font-size:clamp(32px,5vw,56px);font-weight:700;line-height:1.15;margin:12px 0}
.c360-trains form{display:flex;flex-wrap:wrap;gap:16px;align-items:end;margin:24px 0}
.c360-trains label{display:flex;flex-direction:column;gap:8px;flex:1;min-width:180px}
.c360-trains input,.c360-trains select{border:1px solid #b8ccd5;border-radius:10px;padding:12px;width:100%}
.c360-trains button{background:#102c40;color:white;padding:12px 24px;border-radius:10px;min-height:44px}
.c360-course-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:20px}
.c360-course-card{border:1px solid #dce6eb;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px;overflow-wrap:anywhere}
.c360-course-card img{width:100%;aspect-ratio:16/9;object-fit:contain;background:#eef5f6;border-radius:12px}
.c360-course-card h2{font-size:22px;font-weight:700;line-height:1.25}
.c360-course-card p{line-height:1.6}
.c360-trains :focus-visible{outline:3px solid #138575;outline-offset:3px}
</style>
@endsection
@section('content')
<section class="c360-trains">
<header><p>{{ __('CARE360 / TRAINS') }}</p><h1>{{ __('Learn. Develop. Advance.') }}</h1><p>{{ __('Explore published healthcare and mental health training from CNU Medical Institute and SpeakOut Mental Health Outreach.') }}</p></header>
<form method="get" action="{{ route('website.trains') }}">
<label>{{ __('Course name') }}<input type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}"></label>
<label>{{ __('Training provider') }}<select name="provider">
<option value="">{{ __('All providers') }}</option>
<option value="cnu" @if(($filters['provider'] ?? '') === 'cnu') selected @endif>CNU Medical Institute</option>
<option value="speakout" @if(($filters['provider'] ?? '') === 'speakout') selected @endif>SpeakOut Mental Health Outreach</option>
</select></label><button type="submit">{{ __('Search') }}</button>
</form>
@if($errors->any())<p role="alert">{{ __('Please check your search filters.') }}</p>@endif
<div class="c360-course-grid">
@forelse($courses as $course)
<article class="c360-course-card">
<img src="{{ $course->fullImage }}" alt="" loading="lazy">
<p>{{ $course->provider === 'cnu' ? 'CNU Medical Institute' : 'SpeakOut Mental Health Outreach' }}</p>
<h2>{{ $course->title }}</h2>
<p>{{ $course->summary }}</p>
<p>{{ __('Duration') }}: {{ $course->duration }}</p>
<p><strong>{{ $course->provider === 'speakout' ? __('Free') : __('Contact provider for tuition details') }}</strong></p>
</article>
@empty
<p>{{ __('No published courses match your search.') }}</p>
@endforelse
</div>
<div class="mt-6">{{ $courses->links() }}</div>
<p class="mt-6">{{ __('Open Care360 Trains in your Care360 application to access course details and application pathways. Enrollment and approval requirements remain in effect.') }}</p>
</section>
@endsection
