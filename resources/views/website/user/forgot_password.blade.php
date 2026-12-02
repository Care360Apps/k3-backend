@extends('layout.mainlayout',['activePage' => 'login'])
@section('title',__('Forgot Password'))
@section('css')
<style>
.c360-auth{max-width:1200px;margin:24px auto;padding:16px;color:#102c40}
.c360-auth .c360-auth-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:24px;align-items:start;margin:0;padding:0}
.c360-auth .c360-auth-visual{width:100%;background:#102c40;color:white;border-radius:24px;padding:clamp(24px,4vw,48px);overflow:hidden}
.c360-auth .c360-auth-visual img{width:100%;height:auto;max-height:420px;object-fit:contain;margin:24px auto 0}
.c360-auth .c360-auth-form{width:100%;min-width:0;border:1px solid #dce6eb;border-radius:24px;padding:clamp(20px,4vw,40px);background:white}
.c360-auth .c360-auth-form h1{font-size:clamp(26px,3vw,36px);line-height:1.2;font-weight:700}
.c360-auth input:not([type=hidden]):not([type=radio]):not([type=checkbox]){min-height:48px;border:1px solid #b8ccd5;border-radius:10px;max-width:100%;font-size:16px}
.c360-auth button[type=submit]{min-height:48px;background:#102c40;color:white;border-radius:12px;font-weight:650}
.c360-auth .c360-auth-links{display:flex;flex-wrap:wrap;gap:12px 18px}
.c360-auth .signupDiv{min-height:44px;display:flex;align-items:center;gap:8px;border-radius:10px;width:auto;flex:1}
.c360-auth :focus-visible{outline:3px solid #138575;outline-offset:3px}
.c360-auth .invalid-feedback{color:#a61b1b;line-height:1.5}
@media(max-width:800px){.c360-auth .c360-auth-grid{grid-template-columns:1fr}.c360-auth .c360-auth-visual img{max-height:200px}}
</style>
@endsection
@section('content')
<div class="c360-auth">
        @if (session('status'))
         @include('superAdmin.auth.status',[
            'status' => session('status')])
        @endif

        @if(session('error'))
            @include('superAdmin.auth.errors',[
                'error' => session('error')])
        @endif

    <div class="c360-auth-grid">
        <div class="c360-auth-visual">
            <h1 class="font-fira-sans leading-10 font-medium text-3xl mb-10">{{__('Your healthcare journey starts here.')}}</h1>
            <div>
                <img src="{{asset('assets/image/login.png')}}" class="w-full h-3/5" alt="">
            </div>
        </div>
        <div class="c360-auth-form">
            <h1 class="font-fira-sans leading-10 font-normal text-3xl">{{__('Welcome Back,')}}</h1>
            <h1 class="font-fira-sans leading-10 font-medium text-3xl">{{__('Forgot Password For Patient Account')}}</h1>
            <form action="{{ url('/user_forget_password') }}" method="post">
                @csrf
                <div class="pt-5">
                    <label for="email" class="font-fira-sans text-black text-sm font-normal">{{__('Email')}}</label>
                    <input id="email" name="email" autocomplete="email" value="{{ old('email') }}" class="@error('email') is-invalid @enderror w-full text-sm font-fira-sans text-gray block p-2 z-20 border border-white-light" placeholder="{{__('Enter email')}}" required type="email">
                    @error('email')
                    <div class="invalid-feedback">
                        {{ $message }}
                    </div>
                    @enderror
                </div>

                <div class="pt-10">
                    <button type="submit" class="font-fira-sans text-white bg-primary w-full text-sm font-normal py-3">{{__('Send Email')}}</button>
                    <h1 class="font-fira-sans font-medium text-sm leading-5 pt-4 text-center text-primary text-normal"><a href="{{url('/patient-login')}}">{{__('Remember Password?')}} </a></h1>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
