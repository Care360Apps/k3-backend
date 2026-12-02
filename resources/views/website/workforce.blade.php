@extends('layout.mainlayout', ['activePage' => 'workforce', 'title' => __('Care360 Workforce')])
@section('css')
<style>
.c360-workforce{max-width:1200px;margin:24px auto;padding:16px;color:#102c40}
.c360-wf-hero{padding:clamp(24px,5vw,64px);border-radius:24px;background:#102c40;color:#fff}
.c360-wf-hero h1{font-size:clamp(32px,5vw,60px);line-height:1.12;font-weight:700;margin:16px 0}
.c360-wf-hero p{max-width:65ch;line-height:1.7}
.c360-wf-status{border:1px solid #bdddd5;background:#eef8f5;border-radius:14px;padding:18px;margin:24px 0;line-height:1.6}
.c360-wf-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:20px;margin:24px 0}
.c360-wf-card{border:1px solid #dce6eb;border-radius:18px;padding:28px;line-height:1.7;overflow-wrap:anywhere}
.c360-wf-card h2,.c360-wf-section h2{font-size:24px;line-height:1.25;font-weight:700;margin:12px 0}
.c360-wf-card ul{list-style:disc;padding-inline-start:22px;margin:12px 0}
.c360-wf-section{padding:24px 0}
.c360-workforce a{text-decoration:underline;color:#126b60}
.c360-workforce a:focus-visible{outline:3px solid #138575;outline-offset:4px}
</style>
@endsection
@section('content')
<section class="c360-workforce">
    <header class="c360-wf-hero">
        <p>{{ __('CARE360 / WORKFORCE') }}</p>
        <h1>{{ __('Healthcare talent. Meaningful opportunities.') }}</h1>
        <p>{{ __('A dedicated recruitment pathway for healthcare professionals and organizations, with separate accounts and credential review.') }}</p>
    </header>
    <div class="c360-wf-status" role="status">
        @if($applicationsOpen)
            <strong>{{ __('Workforce registration is enabled.') }}</strong>
            <p>{{ __('Open the Workforce section in your Care360 application to create or manage your recruitment account.') }}</p>
        @else
            <strong>{{ __('New Workforce registration is not currently available.') }}</strong>
            <p>{{ __('Registration opens after the required operational and privacy checks. Please do not send credentials or identity documents through unofficial channels.') }}</p>
        @endif
        @if($noticeUrl)
            <p><a href="{{ $noticeUrl }}">{{ __('Read the recruitment privacy notice') }}</a></p>
        @endif
    </div>
    <div class="c360-wf-grid">
        <article class="c360-wf-card">
            <p>{{ __('01 / HEALTHCARE TALENT') }}</p>
            <h2>{{ __('For professionals and graduates') }}</h2>
            <ul>
                <li>{{ __('Create a separate Workforce profile.') }}</li>
                <li>{{ __('Provide qualifications and relevant credentials for review.') }}</li>
                <li>{{ __('Set work availability and listing preferences.') }}</li>
            </ul>
        </article>
        <article class="c360-wf-card">
            <p>{{ __('02 / HEALTHCARE ORGANIZATIONS') }}</p>
            <h2>{{ __('For employers and recruiters') }}</h2>
            <ul>
                <li>{{ __('Create an organization account.') }}</li>
                <li>{{ __('Complete institutional verification.') }}</li>
                <li>{{ __('Access eligible candidate profiles after approval.') }}</li>
            </ul>
        </article>
    </div>
    <section class="c360-wf-section">
        <h2>{{ __('Recruitment workflows') }}</h2>
        @if($careerOpen)
            <p>{{ __('Career workflows are enabled. Access available features in the application, subject to account eligibility and verification.') }}</p>
        @else
            <p>{{ __('Expanded career workflows are not currently enabled.') }}</p>
        @endif
        <h2>{{ __('Privacy and professional standards') }}</h2>
        <p>{{ __('Workforce accounts are separate from clinical patient accounts. Listing and recruitment eligibility depend on current consent and credential verification. Registration does not guarantee employment or professional licensing.') }}</p>
        <p>{{ __('Workforce is intended for adults aged 18 and above.') }}</p>
    </section>
</section>
@endsection
