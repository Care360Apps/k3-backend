@php
    $data = $doctors['data'] ?? $doctors;
@endphp
@forelse ($data as $doctor)
    <article class="c360-provider">
        <button type="button" data-id="{{ $doctor['id'] }}" class="add-favourite self-end text-primary" aria-label="{{ __('Toggle saved doctor') }}" aria-pressed="{{ !empty($doctor['is_fav']) && $doctor['is_fav'] !== 'false' ? 'true' : 'false' }}">
            <i aria-hidden="true" class="{{ ($doctor['is_fav'] ?? false) == 'true' ? 'fa fa-bookmark' : 'fa-regular fa-bookmark' }}"></i>
        </button>
        <img src="{{ url($doctor['fullImage']) }}" alt="" loading="lazy" width="88" height="88">
        <h2>{{ $doctor['name'] }}</h2>
        <p>{{ $doctor['treatment']['name'] ?? '' }} {{ $doctor['category']['name'] ?? '' }}</p>
        <p>{{ $doctor['rate'] }} ({{ $doctor['review'] }} {{ __('reviews') }})</p>
        @foreach (($doctor['hospital'] ?? []) as $hospital)
            @break($loop->iteration > 2)
            @if(is_array($hospital))
                <p>{{ $hospital['name'] ?? '' }}<br>{{ $hospital['address'] ?? '' }}</p>
            @endif
        @endforeach
        <p><strong>{{ $currency }} {{ $doctor['appointment_fees'] }}</strong></p>
        <div class="c360-provider-actions">
            <a href="{{ url('booking/' . $doctor['id'] . '/' . Str::slug($doctor['name'])) }}">{{ __('Make Appointment') }}</a>
            <a href="{{ url('doctor-profile/' . $doctor['id'] . '/' . Str::slug($doctor['name'])) }}">{{ __('View Profile') }}</a>
        </div>
    </article>
@empty
    <p class="p-5">{{ __('No doctors match your search.') }}</p>
@endforelse
