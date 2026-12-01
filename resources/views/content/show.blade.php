<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $content['meta_title'] ?: $content['title'] }}</title>
    @if ($content['meta_description'])<meta name="description" content="{{ $content['meta_description'] }}">@endif
    @if ($content['canonical_url'])<link rel="canonical" href="{{ $content['canonical_url'] }}">@endif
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
