<!doctype HTML>
<html lang="{{ session('locale') === 'Arabic' ? 'ar' : 'en' }}">

<head>
    @php
    $setting = App\Models\Setting::first();
    @endphp
    @php $seo = \App\Support\PublicWebsiteSeo::metadata(request()); @endphp
    <title>{{ $seo['title'] ?? $title ?? __('Care360') }}{{ isset($seo) || isset($title) ? ' | Care360' : '' }}</title>
    @if($seo)
    <meta name="description" content="{{ $seo['description'] }}">
    <link rel="canonical" href="{{ $seo['canonical'] }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Care360">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">
    @else
    <meta name="robots" content="noindex, nofollow">
    @endif
    <meta name="theme-color" content="#102c40">
    <link rel="shortcut icon" type="image/x-icon" href="{{$setting->favicon}}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">



    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css" />

    <link rel="stylesheet" href="{{url('assets/plugins/fancybox/jquery.fancybox.min.css')}}">
    <link rel="stylesheet" type="text/css" href="{{asset('assets_admin/css/select2.min.css')}}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tw-elements/dist/css/index.min.css" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/flowbite/1.6.3/flowbite.min.css" rel="stylesheet" />
    <link href="{{asset('assets/css/style.css')}}" rel="stylesheet">
    <link href="{{asset('assets/css/custom.css')}}" rel="stylesheet">
    <link href="{{asset('css/app.css')}}" rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="{{ asset('assets_admin/css/datatables.min.css') }}" />
    <script type="text/javascript" src="{{ url('assets_admin/js/sweetalert2@10.js') }}"></script>

    @yield('css')
    <style>
        :root {
            --site_color: <?php echo $setting->website_color;
                            ?>;
            --site_color_hover: <?php echo $setting->website_color . '70';
                                ?>;
        }
        .c360-skip {position:absolute;inset-inline-start:16px;top:-100px;z-index:100;background:#102c40;color:white;padding:12px 20px;border-radius:8px;}
        .c360-skip:focus {top:8px;}
        .c360-nav {background:#fff;border-bottom:1px solid #dce6eb;padding:16px 12px;}
        .c360-nav a:focus-visible,.c360-nav button:focus-visible,.c360-footer a:focus-visible {outline:3px solid #138575;outline-offset:4px;}
        .c360-nav #mobile-menu-language-select a {padding:10px 12px;border-radius:10px;}
        .c360-nav #mobile-menu-language-select a[aria-current="page"] {background:#e4f5f0;color:#126b60;}
        .c360-nav .c360-signin {display:inline-flex;align-items:center;min-height:44px;background:#102c40;color:#fff;border-radius:10px;padding:10px 18px;}
        .c360-footer {background:#102c40;color:#fff;padding:24px 0;}
        .c360-footer h2 {color:#a9eddf;}
        .c360-footer .c360-legal {display:flex;flex-wrap:wrap;gap:16px 24px;}
        .c360-footer a {overflow-wrap:anywhere;}
        @media(max-width:767px){.c360-nav #mobile-menu-language-select ul{margin-top:12px;}.c360-nav .c360-signin{padding:8px 12px;}}
    </style>
</head>

@if (session()->has('direction') && session()->get('direction') == 'rtl')
<link rel="stylesheet" href="{{ asset('css/rtl.css') }}">

<body dir="rtl">
    @else

    <body>
        @endif
        <input type="hidden" name="base_url" id="base_url" value="{{ url('/') }}">
        <a class="c360-skip" href="#main-content">{{ __('Skip to content') }}</a>
        @include('layout.partials.navbar_website')

        @if(auth()->check())

            @if(auth()->user()->verify == 0)
            <script>
                var url =  window.location.origin+window.location.pathname;
                var to = url.lastIndexOf('/');
                to = to == -1 ? url.length : to;
                url2 = url.substring(0, to);
                var a = url2 + '/send_otp';
                console.log(a);
                if (window.location.origin + window.location.pathname != a)
                {
                    window.location.replace(a);
                }
            </script>
            @endif
        @endif
        <main id="main-content" tabindex="-1" class="main_content overflow-hidden">
        @if(session('error'))
            @include('superAdmin.auth.errors',['error' => session('error')])
        @endif
            @yield('content')
        </main>
        @include('layout.partials.footer')


        <script src="{{ url('assets/js/jquery.min.js') }}"></script>
        <script type="text/javascript" src="{{ url('assets_admin/js/datatables.min.js') }}"></script>
        <script src="{{ url('assets_admin/js/select2.min.js')}}"></script>
        <script type="text/javascript" src="{{ url('assets/plugins/fancybox/jquery.fancybox.min.js')}}"></script>
        <script src="https://cdn.jsdelivr.net/npm/tw-elements/dist/js/index.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/flowbite/1.6.3/flowbite.js"></script>
        <script src="{{ url('assets/js/custom.js') }}"></script>
        <script src="{{ url('js/app.js') }}"></script>
        @yield('js')
    </body>

</html>
