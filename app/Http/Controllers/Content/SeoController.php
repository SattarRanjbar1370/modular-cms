<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Services\SeoService;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SeoController extends Controller
{
    public function __construct(private readonly SeoService $seo) {}

    public function robots(): Response
    {
        return response($this->seo->robotsText(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): StreamedResponse
    {
        return $this->seo->sitemapResponse();
    }
}
