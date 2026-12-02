@php
    $data = $pharmacies['data'] ?? $pharmacies;
@endphp
@forelse ($data as $pharmacy)
    <article class="c360-service-card">
        <img src="{{ url($pharmacy['fullImage']) }}" alt="" loading="lazy" width="88" height="88">
        <h2>{{ $pharmacy['name'] }}</h2>
        <p>{{ $pharmacy['address'] ?? '' }}</p>
        @if(!empty($pharmacy['openTime']))
            <p>{{ __('Opens At') }} {{ $pharmacy['openTime'] }}</p>
        @endif
        @auth
            <p>{{ $pharmacy['phone'] ?? '' }}</p>
            <p>{{ $pharmacy['email'] ?? '' }}</p>
        @else
            <p><a href="{{ url('patient-login') }}">{{ __('Sign in to view contact details') }}</a></p>
        @endauth
        <div class="c360-service-actions">
            <a href="{{ url('pharmacy-product/' . $pharmacy['id'] . '/' . Str::slug($pharmacy['name'])) }}">{{ __('Browse Products') }}</a>
            <a href="{{ url('pharmacy-details/' . $pharmacy['id'] . '/' . Str::slug($pharmacy['name'])) }}">{{ __('View Profile') }}</a>
        </div>
    </article>
@empty
    <p class="p-5">{{ __('No pharmacies match your search.') }}</p>
@endforelse
