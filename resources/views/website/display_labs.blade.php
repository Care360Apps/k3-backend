@php
    $data = $labs['data'] ?? $labs;
@endphp
@forelse ($data as $lab)
    <article class="c360-service-card">
        <img src="{{ url($lab['fullImage']) }}" alt="" loading="lazy" width="88" height="88">
        <h2>{{ $lab['name'] }}</h2>
        <p>{{ $lab['address'] ?? '' }}</p>
        @if(!empty($lab['openTime']))
            <p>{{ __('Opens At') }} {{ $lab['openTime'] }}</p>
        @endif
        @auth
            <p>{{ $lab['user']['phone'] ?? '' }}</p>
            <p>{{ $lab['user']['email'] ?? '' }}</p>
        @else
            <p><a href="{{ url('patient-login') }}">{{ __('Sign in to view contact details') }}</a></p>
        @endauth
        <div class="c360-service-actions">
            <a href="{{ url('lab_test/' . $lab['id'] . '/' . Str::slug($lab['name'])) }}">{{ __('Test Report') }}</a>
        </div>
    </article>
@empty
    <p class="p-5">{{ __('No laboratories match your search.') }}</p>
@endforelse
