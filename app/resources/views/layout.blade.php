@php($adminArea=request()->is('admin','admin/*')||request()->routeIs('login'))
@php($publicPage=request()->routeIs('catalog','novelties','album','rankings','rankings.sample','rankings.statistics','policies.show','contact','contact.send','feedback.index','discounts','discounts.history','artists.*','public-stores.*'))
<!doctype html><html lang="es"><head>@include('analytics.tag-manager-head')<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#14231e">@include('seo-head')<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48 96x96" type="image/x-icon"><link rel="icon" href="{{ asset('favicon.png') }}" sizes="96x96" type="image/png"><link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}" sizes="180x180"><link rel="stylesheet" href="{{ asset('style.css') }}?v=2"><link rel="stylesheet" href="{{ asset('storefront.css') }}?v=8"><link rel="stylesheet" href="{{ asset('mobile.css') }}?v=4" media="(max-width:640px)"><link rel="stylesheet" href="{{ asset('discovery.css') }}?v=1"><link rel="stylesheet" href="{{ asset('home-refresh.css') }}?v=5"><script src="{{ asset('storefront.js') }}?v=8" defer></script><script src="{{ asset('recommendations.js') }}?v=4" defer></script>@if($adminArea) <link rel="stylesheet" href="{{ asset('admin-shell.css') }}?v=2"> @endif<link rel="stylesheet" href="{{ asset('artist-autocomplete.css') }}?v=1"><script src="{{ asset('artist-autocomplete.js') }}?v=1" defer></script>
@if($publicPage)
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-7833096724151035" crossorigin="anonymous"></script>
@endif
</head>
<body class="{{ $adminArea?'admin-workspace':'' }} {{ $publicPage?'storefront':'workspace' }} {{ ($isLanding??false)?'landing':'' }}">
@include('analytics.tag-manager-body')
@include('record-loader')
<a class="skip-link" href="#contenido">Saltar al contenido</a>
<div class="announcement">La música es tuya. Elige dónde comprarla. <span>CDs y vinilos, en un solo lugar.</span></div>
@if($adminArea) @include('admin-navigation') @else
<header class="site-header"><a class="brand" href="{{ route('catalog') }}" aria-label="solodiscos.com.mx, inicio"><span class="disc" aria-hidden="true"></span><span class="wordmark">solo<span>discos</span><span class="brand-domain">.com.mx</span><i></i></span></a>
<nav class="main-nav" aria-label="Navegación principal"><a href="{{ route('catalog') }}" @class(['nav-current'=>request()->routeIs('catalog')&&!request('format')])>Inicio</a><a href="{{ route('catalog',['format'=>'vinyl']) }}" @class(['nav-current'=>!request()->routeIs('public-stores.*','novelties')&&request('format')==='vinyl'])>Vinilos</a><a href="{{ route('catalog',['format'=>'cd']) }}" @class(['nav-current'=>!request()->routeIs('public-stores.*','novelties')&&request('format')==='cd'])>CDs</a><a href="{{ route('novelties') }}" @class(['nav-current'=>request()->routeIs('novelties')])>Novedades</a><a href="{{ route('public-stores.index') }}" @class(['nav-current'=>request()->routeIs('public-stores.*')])>Tiendas</a><a href="{{ route('rankings') }}">Top 10 Tiendas</a><a href="{{ route('discounts') }}">Descuentos</a></nav>
<a class="header-search" href="{{ route('catalog') }}#buscar" aria-label="Buscar discos"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></a></header>
@endif

<main id="contenido">
@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@yield('content')</main>
@if($adminArea)
<footer class="admin-footer"><span>SoloDiscos · Administración</span><a href="{{ route('catalog') }}">Ver sitio público →</a></footer>
@else
<footer class="site-footer"><div class="footer-inner"><div class="footer-about"><a class="brand" href="{{ route('catalog') }}"><span class="disc" aria-hidden="true"></span><span class="wordmark">solo<span>discos</span><span class="brand-domain">.com.mx</span><i></i></span></a><p>Menos tiempo buscando.<br>Más tiempo escuchando.</p><small>Compara precios de CDs y vinilos en tiendas de México.</small></div><div><h3>Encuentra tu próximo disco</h3><a href="{{ route('catalog',['format'=>'vinyl']) }}">Explorar vinilos</a><a href="{{ route('catalog',['format'=>'cd']) }}">Explorar CDs</a><a href="{{ route('catalog',['condition'=>'used']) }}">Discos usados</a><a href="{{ route('artists.index') }}">Explorar artistas</a><a href="{{ route('public-stores.index') }}">Tiendas de discos</a></div><div><h3>Compra con información</h3><p>Comparas aquí y compras directamente en cada tienda. SoloDiscos no vende los discos ni recibe el pago de tus compras.</p></div></div><nav class="footer-policies" aria-label="Información y políticas"><a href="{{ route('feedback.index') }}">Opiniones de la comunidad</a><a href="{{ route('contact') }}">Contacto</a><a href="{{ route('portal.login') }}">Portal para tiendas</a>@foreach((config('policies.pages') ?? []) as $key=>$page)<a href="{{ route('policies.show',$key) }}">{{ $page['label'] }}</a>@endforeach</nav><div class="footer-bottom"><span>© {{ date('Y') }} SoloDiscos · Hecho para quienes escuchan.</span><small>Precios en pesos mexicanos (MXN) + envío. Confirma precio, stock y edición en la tienda.</small></div></footer>
@endif
@if(request()->routeIs('catalog','novelties','album','rankings*','discounts*','artists.*','public-stores.*')) @include('feedback.prompt') @endif
@if(request()->routeIs('catalog','novelties','album','rankings*','discounts*','artists.*','public-stores.*')) @include('chatbot') @endif
@unless(request()->is('admin','admin/*','tiendas','tiendas/*','login','novedades/baja/*')) @include('mobile-share') @endunless
@if(request()->attributes->get('measure_visit'))
<script>
(() => {
    if (navigator.webdriver || !navigator.cookieEnabled) return;
    let timer;
    function checkVisibility() {
        clearTimeout(timer);
        if (document.visibilityState !== 'visible') return;
        timer = setTimeout(() => {
            if (document.visibilityState !== 'visible') return;
            document.removeEventListener('visibilitychange', checkVisibility);
            fetch(@js(route('traffic.confirm', [], false)), {
                method: 'POST', keepalive: true, mode: 'same-origin',
                headers: {'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json'}
            }).catch(() => {});
        }, 800);
    }
    document.addEventListener('visibilitychange', checkVisibility);
    checkVisibility();
})();
</script>
@endif
</body></html>
