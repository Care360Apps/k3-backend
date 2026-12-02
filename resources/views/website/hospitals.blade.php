@extends('layout.mainlayout', ['activePage' => 'hospitals', 'title' => __('Hospital directory')])
@section('css')
<style>
.c360-hospitals{max-width:1200px;margin:24px auto;padding:16px;color:#102c40}
.c360-hospital-hero{background:#102c40;color:white;border-radius:24px;padding:clamp(24px,5vw,60px)}
.c360-hospital-hero h1{font-size:clamp(32px,5vw,54px);font-weight:700;line-height:1.15;margin-bottom:16px}
.c360-hospital-search{display:flex;flex-wrap:wrap;gap:16px;align-items:end;margin:24px 0}
.c360-hospital-search label{display:flex;flex-direction:column;gap:8px;flex:1;min-width:180px}
.c360-hospital-search input,.c360-hospital-search select{border:1px solid #b8ccd5;border-radius:10px;padding:12px;width:100%;color:#102c40;background:white}
.c360-hospital-search button{background:#102c40;color:white;border-radius:10px;padding:12px 24px;min-height:44px}
.c360-hospital-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px}
.c360-hospital-card{border:1px solid #dce6eb;border-radius:18px;padding:24px;overflow-wrap:anywhere}
.c360-hospital-card h2{font-size:21px;font-weight:700;margin:10px 0}
.c360-hospital-card p{line-height:1.6;margin-bottom:8px}
.c360-hospitals :focus-visible{outline:3px solid #138575;outline-offset:3px}
</style>
@endsection
@section('content')
<section class="c360-hospitals">
<header class="c360-hospital-hero">
<h1>{{ __('Find a hospital') }}</h1>
<p>{{ __('Explore reviewed hospital listings in FCT, Nasarawa and Plateau.') }}</p>
<p>{{ __('Confirm service availability directly with the facility. This directory is not an emergency dispatch service.') }}</p>
</header>
<form method="get" action="{{ route('website.hospitals') }}" class="c360-hospital-search">
<label>{{ __('Hospital name') }}<input type="search" name="search" maxlength="100" value="{{ $validated['search'] ?? '' }}"></label>
<label>{{ __('State') }}<select name="state"><option value="">{{ __('All supported states') }}</option>
@foreach(['FCT','Nasarawa','Plateau'] as $state)
<option value="{{ $state }}" @if(($validated['state'] ?? '') === $state) selected @endif>{{ $state }}</option>
@endforeach
</select></label>
<button type="submit">{{ __('Search') }}</button>
</form>
@if($errors->any())<p role="alert">{{ __('Please check your search filters.') }}</p>@endif
<div class="c360-hospital-grid">
@forelse($hospitals as $hospital)
<article class="c360-hospital-card">
<p>{{ $hospital->state }} · {{ $hospital->lga }}</p>
<h2>{{ $hospital->name }}</h2>
<p>{{ $hospital->address }}</p>
@if($hospital->last_verified_at)<p>{{ __('Last reviewed') }}: {{ $hospital->last_verified_at }}</p>@endif
</article>
@empty
<p>{{ __('No published hospitals match your search.') }}</p>
@endforelse
</div>
<div class="mt-6">{{ $hospitals->links() }}</div>
</section>
@endsection
