<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Services\ContentPresenter;
use App\Services\ContentService;
use Illuminate\View\View;

class PublicContentController extends Controller
{
    public function __construct(
        private readonly ContentService $content,
        private readonly ContentPresenter $presenter,
    ) {}

    public function post(string $slug): View
    {
        $post = $this->content->publicPost($slug);

        return view('content.show', ['content' => $this->presenter->public($post)]);
    }

    public function page(string $slug): View
    {
        $page = $this->content->publicPage($slug);

        return view('content.show', ['content' => $this->presenter->public($page)]);
    }
}
