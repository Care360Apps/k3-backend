@extends('layout.mainlayout',['activePage' => 'labs'])

@section('css')
<style>
.c360-service-hero{background:#102c40;color:#fff;padding:clamp(24px,5vw,64px) 16px;border-radius:24px;margin:20px auto;max-width:1320px;}
.c360-service-hero h1{font-size:clamp(30px,4vw,52px);line-height:1.15;}
.c360-service-hero p{color:#e2edf2;line-height:1.5;}
.c360-service-hero input{color:#102c40;border-radius:10px;max-width:100%;}
.c360-service-hero button{border-radius:10px;}
.dispLabs{gap:16px;padding:12px;align-items:stretch;}
.c360-service-card{display:flex;flex-direction:column;gap:12px;padding:22px;border:1px solid #dce6eb;border-radius:18px;background:white;color:#102c40;box-shadow:0 6px 20px rgba(16,44,64,.06);min-width:0;overflow-wrap:anywhere;}
.c360-service-card img{width:88px;height:88px;object-fit:cover;border-radius:18px;}
.c360-service-card h2{font-size:20px;font-weight:700;line-height:1.3;}
.c360-service-card p{font-size:14px;line-height:1.5;}
.c360-service-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:auto;}
.c360-service-actions a{display:inline-flex;align-items:center;padding:12px;border-radius:10px;min-height:44px;background:#102c40;color:white;}
.c360-service-actions a:focus-visible{outline:3px solid #138575;outline-offset:3px;}
#filter_form{padding:16px;border:1px solid #dce6eb;border-radius:16px;}
</style>
@endsection

@section('content')
{{-- Your Home For Health --}}
<div class="c360-service-hero">
    <h1 class="font-fira-sans font-semibold text-5xl text-center leading-10">{{ __('Find diagnostic services') }}</h1>
    <div class="p-5">
        <p class="font-fira-sans font-normal text-lg text-center leading-5 text-gray">{{ __('Explore laboratories and available tests') }}</p>
    </div>
    <form id="searchForm" action="{{ url('all-labs') }}" method="post" data-directory="dispLabs" data-lat="lab_lat" data-lng="lab_lang" data-loading="{{ __('Searching…') }}" data-error="{{ __('Search failed. Please try again.') }}" data-location-ready="{{ __('Location selected. Select Search to find nearby services.') }}" data-location-error="{{ __('Location unavailable. You can still search by name.') }}" data-location-cleared="{{ __('Location cleared.') }}">
        @csrf
        <div class="flex justify-center  2xl:flex-row xl:flex-row xlg:flex-row lg:flex-row xmd:flex-row md:flex-row sm:flex-row msm:flex-col xsm:flex-col xxsm:flex-col space-x-5 xmd:space-y-0 sm:space-y-0 sm:space-x-5 msm:space-x-0 xsm:space-x-0 xxsm:space-x-0 msm:p-5 msm:space-y-2 xsm:space-y-2 xsm:p-5 xxsm:space-y-2 xxsm:p-2">
            <div class="relative">
                <div class="flex absolute inset-y-0 left-0 items-center pl-3 pointer-events-none">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </div>
                <input type="search" name="search_val" id="default-search" aria-label="{{ __('Search laboratories') }}" class="block p-2 pl-10 text-sm border border-white-light 2xl:w-96 xmd:w-72 sm:w-40 h-12" placeholder="{{__('Search Laboratory...')}}">
            </div>
            <div class="relative">
                <div class="flex absolute inset-y-0 left-0 items-center pl-3 pointer-events-none">
                    <i class="fa-solid fa-location-dot"></i>
                </div>
                <button type="button" id="directory-location" class="bg-white text-black rounded-lg px-8 py-3 min-h-12">{{ __('Use my location') }}</button>
                    <button type="button" id="directory-clear-location" class="bg-white text-black rounded-lg px-3 py-3">{{ __('Clear') }}</button>
                <input type="hidden" name="lab_lat">
                <input type="hidden" name="lab_lang">
            </div>
            
            <button type="submit" class="text-white bg-primary text-center px-6 py-2 text-base font-normal leading-5 font-fira-sans sm:w-32 msm:w-32 xsm:w-32 xxsm:w-32 h-12"><i class="fa-solid fa-magnifying-glass"></i> {{__('Search')}}</button>
        </div>
    </form>
    <p id="directory-location-status" role="status" class="text-center px-4 py-2">{{ __('Location is optional. Search by name without sharing your location.') }}</p>
    <p id="directory-search-status" role="status" class="text-center px-4 py-2"></p>
</div>

<div class="xl:w-3/4 mx-auto mb-16">
    <div class="flex pt-5 2xl:flex-row xl:flex-row xlg:flex-row lg:flex-row xmd:flex-row md:flex-row sm:flex-row xsm:flex-col xxsm:flex-col xxsm:mx-5 xl:mx-0 2xl:mx-0">
        <div class="2xl:w-1/4 xl:w-1/4 xlg:w-1/4 lg:w-1/4 sm:w-60 px-4 space-y-7 py-5">
            <form id="filter_form">
                <div>
                    <h1 class="font-fira-sans font-medium text-base leading-5 text-black-dark">{{__('Categories')}}</h1>
                    <div class="form-check p-1">
                        <input class="form-check-input appearance-none h-4 w-4 border border-gray-light rounded-sm bg-white-50 checked:bg-primary checked:border-primary focus:outline-none transition duration-200 mt-1 align-top bg-no-repeat bg-center bg-contain float-left mr-2 cursor-pointer" name="select_specialist" type="checkbox" value="latest" id="latest">
                        <label class="form-check-label font-fira-sans font-normal text-sm leading-4 inline-block text-black" for="latest"> {{__('Latest') }}
                        </label>
                    </div>
                    <div class="form-check p-1">
                        <input class="form-check-input appearance-none h-4 w-4 border border-gray-light rounded-sm bg-white-50 checked:bg-primary checked:border-primary focus:outline-none transition duration-200 mt-1 align-top bg-no-repeat bg-center bg-contain float-left mr-2 cursor-pointer" name="select_specialist" type="checkbox" value="availability" id="availability">
                        <label class="form-check-label font-fira-sans font-normal text-sm leading-4 inline-block text-black" for="availability">
                            {{__('Availability') }}
                        </label>
                    </div>
                </div>
            </form>
        </div>
        <div class="w-full">
            <div class="grid grid-cols-1 sm:grid-cols-1 lg:grid-cols-2 xlg:grid-cols-3 dispLabs" aria-live="polite">
                @include('website.display_labs')
            </div>
        </div>
    </div>
    <div class="text-center py-8">
    <button id="more-doctor" type="button" @if($labs['current_page'] >= $labs['last_page']) hidden @endif class="text-sm text-primary border border-primary rounded-lg py-3 px-6">{{ __('View More') }}</button>
</div>
</div>
@endsection

@section('js')
<script src="{{ url('assets/js/care360-directory-search.js') }}"></script>
@endsection
