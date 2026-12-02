@extends('layout.mainlayout', ['activePage' => $platform, 'title' => $platform === 'patient' ? 'Care360 Patient' : 'Care360 Plus'])
@section('css')
<style>
.c360-platform{max-width:1200px;margin:24px auto;padding:16px;color:#102c40}
.c360-platform header{border-radius:26px;padding:clamp(28px,6vw,72px);background:#102c40;color:white;line-height:1.65}
.c360-platform.patient header{background:#eef8f5;color:#102c40;border:1px solid #bdddd5}
.c360-platform h1{font-size:clamp(36px,6vw,68px);font-weight:700;line-height:1.08;margin:16px 0}
.c360-platform header p{max-width:62ch}
.c360-platform h2{font-size:26px;font-weight:700;margin:24px 0 16px}
.c360-platform h3{font-size:21px;font-weight:700;margin-bottom:10px}
.c360-platform-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:24px}
.c360-platform-actions a{display:inline-flex;align-items:center;padding:12px 20px;min-height:44px;background:#a9eddf;color:#102c40;border-radius:12px;font-weight:650}
.c360-platform.patient .c360-platform-actions a{background:#102c40;color:white}
.c360-platform-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,270px),1fr));gap:16px}
.c360-platform-grid article{padding:24px;border:1px solid #dce6eb;border-radius:18px;line-height:1.65;display:flex;flex-direction:column;gap:12px}
.c360-platform-grid a{color:#126b60;text-decoration:underline;margin-top:auto;min-height:44px;display:flex;align-items:center}
.c360-platform aside{background:#eef5f6;border-radius:16px;padding:24px;margin-top:24px;line-height:1.7}
.c360-platform :focus-visible{outline:3px solid #138575;outline-offset:4px}
</style>
@endsection
@section('content')
<section class="c360-platform {{ $platform }}">
@if($platform === 'patient')
    <header>
        <p>{{ __('CARE360 / PATIENT') }}</p>
        <h1>{{ __('Your healthcare journey, connected.') }}</h1>
        <p>{{ __('Discover healthcare professionals and facilities, access available services and manage your patient account.') }}</p>
        <div class="c360-platform-actions">
            <a href="{{ url('patient-login') }}">{{ __('Patient sign in') }}</a>
            <a href="{{ url('signup') }}">{{ __('Create a patient account') }}</a>
        </div>
    </header>
    <h2>{{ __('Explore healthcare services') }}</h2>
    <div class="c360-platform-grid">
        @foreach([['Find a doctor','Explore available doctors and appointment options.','show-doctors'],['Hospitals','Browse reviewed hospital listings in supported states.','hospitals'],['Pharmacies','Explore pharmacy services and available products.','all-pharmacies'],['Diagnostics','Find laboratories and access available testing services.','all-labs']] as $service)
            <article><h3>{{ __($service[0]) }}</h3><p>{{ __($service[1]) }}</p><a href="{{ url($service[2]) }}">{{ __('Explore') }} {{ __($service[0]) }}</a></article>
        @endforeach
    </div>
    <aside>{{ __('Clinical services depend on provider availability and eligibility. Care360 is not an emergency dispatch service.') }} <a href="{{ url('privacy-policy') }}">{{ __('Privacy policy') }}</a></aside>
@else
    <header>
        <p>{{ __('CARE360 / PLUS') }}</p>
        <h1>{{ __('A connected platform for healthcare professionals.') }}</h1>
        <p>{{ __('Choose your professional account pathway. Registration, credential review and applicable service requirements remain in effect.') }}</p>
        <div class="c360-platform-actions">
            <a href="{{ url('doctor/doctor_login') }}">{{ __('Doctor sign in') }}</a>
            <a href="{{ url('provider_login') }}">{{ __('Provider sign in') }}</a>
        </div>
    </header>
    <h2>{{ __('Choose your professional pathway') }}</h2>
    <div class="c360-platform-grid">
        <article><h3>{{ __('Doctors') }}</h3><p>{{ __('Apply for a doctor account and complete the existing professional onboarding process.') }}</p><a href="{{ url('doctor/doctor_signup') }}">{{ __('Doctor registration') }}</a></article>
        <article><h3>{{ __('Other healthcare providers') }}</h3><p>{{ __('Register through the existing provider pathway and complete eligibility checks.') }}</p><a href="{{ url('provider_signup') }}">{{ __('Provider registration') }}</a></article>
        <article><h3>Care360 Workforce</h3><p>{{ __('Explore the separate recruitment platform and current registration status.') }}</p><a href="{{ route('website.workforce') }}">{{ __('Explore Workforce') }}</a></article>
        <article><h3>Care360 Trains</h3><p>{{ __('Explore published healthcare and professional development courses.') }}</p><a href="{{ route('website.trains') }}">{{ __('Browse training') }}</a></article>
    </div>
    <aside>{{ __('Professional registration does not guarantee approval or authorize clinical practice. Access depends on verification, credentials and existing account requirements.') }} <a href="{{ url('privacy-policy') }}">{{ __('Privacy policy') }}</a></aside>
@endif
</section>
@endsection
