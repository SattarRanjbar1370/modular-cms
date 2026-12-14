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
    <style>body{max-width:820px;margin:40px auto;padding:0 20px;font-family:Tahoma,Arial,sans-serif;color:#182230;line-height:2}h1{line-height:1.4}article{font-size:18px}pre{white-space:pre-wrap;font-family:inherit;background:#f5f7fb;padding:16px;border-radius:10px}.cms-gallery{margin:2rem 0;padding:1rem;border:1px solid #dce5eb;border-radius:14px}.cms-gallery-title{margin:.2rem 0;font-size:1.35rem}.cms-gallery-description{margin:.2rem 0 1rem;color:#526170}.cms-gallery-items{display:grid;grid-template-columns:repeat(var(--gallery-columns),minmax(0,1fr));gap:.8rem}.cms-gallery-slider .cms-gallery-items{display:flex;overflow-x:auto;scroll-snap-type:x mandatory}.cms-gallery-slider .cms-gallery-item{flex:0 0 min(82%,420px);scroll-snap-align:start}.cms-gallery-item{margin:0}.cms-gallery-item img{display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:cover;border-radius:10px}.cms-gallery-item a{display:block}.cms-gallery-item figcaption{font-size:.9rem;color:#526170;padding:.35rem .1rem}@media(max-width:600px){.cms-gallery-items{grid-template-columns:repeat(min(2,var(--gallery-columns)),minmax(0,1fr))}.cms-gallery-slider .cms-gallery-items{display:flex}}</style>
    <script>document.addEventListener('click',function(e){var link=e.target.closest('[data-gallery-lightbox]');if(!link)return;e.preventDefault();var d=document.createElement('dialog');d.className='cms-lightbox';d.innerHTML='<button type="button" aria-label="بستن">×</button><img src="'+link.href.replace(/&/g,'&amp;')+'" alt="'+(link.querySelector('img')?.alt||'')+'">';d.style.cssText='max-width:92vw;border:0;border-radius:12px;padding:12px';d.querySelector('button').onclick=function(){d.close();d.remove()};d.addEventListener('click',function(x){if(x.target===d){d.close();d.remove()}});document.body.appendChild(d);d.showModal()});</script>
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
