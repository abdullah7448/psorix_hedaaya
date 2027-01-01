<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>@yield('title', setting('store.name'))</title>
<meta name="description" content="@yield('description', '')">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#14532D">
@yield('head')
@include('partials.gtm')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
{{-- Fonts: Hind Siliguri (Bangla), Poppins (English headings / numbers), Inter (English text).
     Fonts load without blocking the first paint (system font shows until they arrive). --}}
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Poppins:wght@600;700&family=Inter:wght@400;600&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
{{-- Hind Siliguri's "1" / "১" is hard to read at small sizes. This loads ONLY those two characters from Noto Sans Bengali,
     and store.css lists Noto Sans Bengali first, so every other letter still comes from Hind Siliguri. --}}
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600;700&text=%E0%A7%A71&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
<noscript><link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Poppins:wght@600;700&family=Inter:wght@400;600&display=swap" rel="stylesheet"></noscript>
{{-- Inlined so the first paint does not wait for a second request. Edit public/css/store.css as usual. --}}
<style>{!! file_get_contents(public_path('css/store.css')) !!}</style>
<link rel="icon" href="{{ asset(ltrim((string) setting('store.logo', 'images/hedaaya-logo.png'), '/')) }}">
</head>
<body>
@if($gtmNoscript = \App\Support\Gtm::id(request()))<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $gtmNoscript }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>@endif
@yield('body')

<footer class="ftr">
  <div class="wrap">
    <nav class="ftr-links">
      <a href="{{ route('page', 'privacy') }}">Privacy Policy</a>
      <a href="{{ route('page', 'terms') }}">Terms</a>
      <a href="{{ route('page', 'refund') }}">Refund Policy</a>
    </nav>
    <p>Copyright © Hedaaya. All Rights Reserved.</p>
    <p class="tag">HEDAAYA <b>SCALP CARE</b> · BANGLADESH</p>
  </div>
</footer>
@yield('scripts')
</body>
</html>
