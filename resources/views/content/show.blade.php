<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}">
    <meta name="robots" content="{{ $seo['robots'] }}">
    <link rel="canonical" href="{{ $seo['canonical'] }}">
    <meta property="og:type" content="{{ $seo['type'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">
    <meta property="og:site_name" content="{{ $seo['site_name'] }}">
    <meta property="og:title" content="{{ $seo['og_title'] }}">
    <meta property="og:description" content="{{ $seo['og_description'] }}">
    @if ($seo['og_image'])<meta property="og:image" content="{{ $seo['og_image'] }}"><meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="{{ $seo['og_image'] }}">@else<meta name="twitter:card" content="summary">@endif
    <meta name="twitter:title" content="{{ $seo['og_title'] }}">
    <meta name="twitter:description" content="{{ $seo['og_description'] }}">
    <script type="application/ld+json">@json($structuredData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)</script>
    <style>body{max-width:820px;margin:40px auto;padding:0 20px;font-family:Tahoma,Arial,sans-serif;color:#182230;line-height:2}h1{line-height:1.4}article{font-size:18px}pre{white-space:pre-wrap;font-family:inherit;background:#f5f7fb;padding:16px;border-radius:10px}</style>
</head>
<body>
<main>
    <p><a href="/">Modular CMS</a></p>
    <h1>{{ $content['title'] }}</h1>
    <article>
        @if ($content['body_format'] === 'html')
            {!! $content['body'] !!}
        @else
            <pre>{{ $content['body'] }}</pre>
        @endif
    </article>
</main>
</body>
</html>
