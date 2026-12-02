@extends('layout.mainlayout', ['activePage' => 'doctors'])

@section('css')
    <style>
        .c360-directory-hero {background:#102c40;color:white;padding:clamp(24px,5vw,64px) 16px;border-radius:24px;margin:20px auto;max-width:1320px;}
        .c360-directory-hero h1 {font-size:clamp(30px,4vw,52px);line-height:1.15;}
        .c360-directory-hero p {color:#e2edf2;line-height:1.5;}
        .c360-directory-hero input {color:#102c40;border-radius:10px;max-width:100%;}
        .c360-directory-hero button {border-radius:10px;}
        .dispDoctor {gap:16px;align-items:stretch;padding:12px;}
        .c360-provider {display:flex;flex-direction:column;gap:14px;padding:22px;border:1px solid #dce6eb;border-radius:18px;background:white;color:#102c40;box-shadow:0 6px 20px rgba(16,44,64,.06);min-width:0;overflow-wrap:anywhere;}
        .c360-provider img {width:88px;height:88px;object-fit:cover;border-radius:50%;}
        .c360-provider h2 {font-size:20px;font-weight:700;line-height:1.3;}
        .c360-provider p {font-size:14px;line-height:1.5;}
        .c360-provider-actions {display:flex;flex-wrap:wrap;gap:10px;margin-top:auto;}
        .c360-provider-actions a {padding:12px;border-radius:10px;min-height:44px;background:#102c40;color:white;}
        .c360-provider-actions a:last-child {background:#e4f5f0;color:#102c40;}
        .c360-provider a:focus-visible,.c360-provider button:focus-visible {outline:3px solid #138575;outline-offset:3px;}
        #filter_form {padding:16px;border:1px solid #dce6eb;border-radius:16px;}
    </style>
@endsection

@section('content')
    {{-- Your Home For Health --}}
    <div class="c360-directory-hero">
        <h1 class="font-fira-sans font-semibold text-5xl text-center leading-10">{{ __('Find your healthcare professional') }}</h1>
        <div class="p-5">
            <p class="font-fira-sans font-normal text-lg text-center leading-5 text-gray">
                {{ __('Find Better. Appoint Better') }}</p>
        </div>
        {{-- Search bar --}}
        <form id="searchForm" action="{{ url('show-doctors') }}" method="post" data-directory="dispDoctor" data-lat="doc_lat" data-lng="doc_lang" data-loading="{{ __('Searching…') }}" data-error="{{ __('Search failed. Please try again.') }}" data-location-ready="{{ __('Location selected. Select Search to find nearby services.') }}" data-location-error="{{ __('Location unavailable. You can still search by name.') }}" data-location-cleared="{{ __('Location cleared.') }}">
            @csrf
            <div class="flex justify-center 2xl:flex-row xl:flex-row xlg:flex-row lg:flex-row xmd:flex-row md:flex-row sm:flex-row msm:flex-col
                xsm:flex-col xxsm:flex-col space-x-5 xmd:space-y-0 sm:space-y-0 sm:space-x-5 msm:space-x-0 xsm:space-x-0 xxsm:space-x-0 msm:p-5 msm:space-y-2 xsm:space-y-2 xsm:p-5 xxsm:space-y-2 xxsm:p-2">
                <div class="relative">
                    <div class="flex absolute inset-y-0 left-0 items-center pl-3 pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </div>
                    <input type="search" name="search_doctor" aria-label="{{ __('Search doctors') }}" class="block p-2 pl-10 text-sm text-black-700 bg-white-50 border border-white-light 2xl:w-96 xmd:w-72 !sm:w-32 msm:w-40 h-12" placeholder="{{ __('Search Doctor...') }}">
                </div>
                <div class="relative">
                    <div class="flex absolute inset-y-0 left-0 items-center pl-3 pointer-events-none">
                        <i class="fa-solid fa-location-dot"></i>
                    </div>
                    
                    <button type="button" id="directory-location" class="bg-white text-black rounded-lg px-8 py-3 min-h-12">{{ __('Use my location') }}</button>
                    <button type="button" id="directory-clear-location" class="bg-white text-black rounded-lg px-3 py-3">{{ __('Clear') }}</button>
                    <input type="hidden" name="doc_lat">
                    <input type="hidden" name="doc_lang">
                </div>
                <button type="submit" class="text-white bg-primary text-center px-6 py-2 text-base font-normal leading-5 font-fira-sans sm:w-32 msm:w-32 xsm:w-32 xxsm:w-32 h-12"><i
                        class="fa-solid fa-magnifying-glass"></i> {{ __('Search') }}</button>
            </div>
        </form>
    <p id="directory-location-status" role="status" class="text-center px-4 py-2">{{ __('Location is optional. Search by name without sharing your location.') }}</p>
    <p id="directory-search-status" role="status" class="text-center px-4 py-2"></p>
    </div>

    <div class="xl:w-3/4 mx-auto">
        <div class="flex pt-5 2xl:flex-row xl:flex-row xlg:flex-row lg:flex-row xmd:flex-row md:flex-row sm:flex-row xsm:flex-col xxsm:flex-col">
            {{-- side bar --}}
            <div class="2xl:w-1/4 xl:w-1/4 xlg:w-1/4 lg:w-1/4 sm:w-72 px-4 py-5">
                <form id="filter_form" method="post">
                    <div class="flex justify-center">
                        <div class="w-full">
                            <select name="sort_by"
                                class="form-select appearance-none block w-full px-3 py-1.5 text-sm font-normal text-gray bg-white-50 bg-clip-padding bg-no-repeat border border-solid border-white-light transition ease-in-out m-0 focus:text-gray-700 focus:bg-white-50 focus:border-primary focus:outline-none"
                                aria-label="{{ __('Sort doctors') }}">
                                <option value="" selected>{{ __('Sort By') }}</option>
                                <option value="rating">{{ __('Rating') }}</option>
                                <option value="popular">{{ __('Popular') }}</option>
                                <option value="latest">{{ __('Latest') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-2">
                        <h1 class="font-fira-sans font-medium text-base leading-5 text-black-dark mt-5">{{ __('Gender') }}
                        </h1>
                        <div class="form-check p-1">
                            <input class=""
                                name="gender_type" type="radio" value="male" id="male">
                            <label class="font-fira-sans form-check-label inline-block font-normal text-black text-sm leading-4"
                                for="male">
                                {{ __('Male') }}
                            </label>
                        </div>
                        <div class="form-check p-1">
                            <input
                                class=" "
                                name="gender_type" type="radio" value="female" id="female">
                            <label
                                class="font-fira-sans form-check-label inline-block font-normal text-black text-sm leading-4"
                                for="female">
                                {{ __('Female') }}
                            </label>
                        </div>
                    </div>
                    <div>
                        <h1 class="font-fira-sans font-medium text-base leading-5 text-black-dark mt-5">
                            {{ __('Select Specialist') }}
                        </h1>
                        @foreach ($categories as $category)
                            <div class="form-check p-1">
                                <input name="select_specialist"
                                    class="form-check-input appearance-none h-4 w-4 border border-white-light rounded-sm bg-white checked:bg-primary checked:border-primary focus:outline-none transition duration-200 mt-1 align-top bg-no-repeat bg-center bg-contain float-left mr-2 cursor-pointer"
                                    type="checkbox" value="{{ $category->id }}" id="category{{ $category->id }}">
                                <label
                                    class="font-fira-sans form-check-label inline-block font-normal text-black text-sm leading-4"
                                    for="category{{ $category->id }}">
                                    {{ __($category->name) }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                </form>
            </div>

            <div class="w-full">
                <div class="grid grid-cols-1 sm:grid-cols-1 md:grid-cols-1 xlg:grid-cols-2 lg:grid-cols-2 2xl:grid-cols-3 dispDoctor" aria-live="polite">
                    @include('website.display_doctors', ['doctor' => $doctors])
                </div>
            </div>
        </div>
        <div class="text-center py-8">
    <button id="more-doctor" type="button" @if($doctors['current_page'] >= $doctors['last_page']) hidden @endif class="text-sm text-primary border border-primary rounded-lg py-3 px-6">{{ __('View More') }}</button>
</div>
</div>
@endsection
@section('js')
<script src="{{ url('assets/js/care360-directory-search.js') }}"></script>
@endsection
