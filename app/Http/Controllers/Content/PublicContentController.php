<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Services\ContentBodyRenderer;
use App\Services\ContentPresenter;
use App\Services\ContentService;
use App\Services\SeoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PublicContentController extends Controller
{
    public function __construct(
        private readonly ContentService $content,
        private readonly ContentPresenter $presenter,
        private readonly SeoService $seo,
        private readonly ContentBodyRenderer $bodyRenderer,
    ) {}

    public function post(string $slug): View|RedirectResponse
    {
        try {
            $post = $this->content->publicPost($slug);
        } catch (ModelNotFoundException) {
            $target = $this->content->publicPostRedirectTarget($slug);
            abort_unless($target, 404);

            return redirect('/posts/'.rawurlencode($target), 301);
        }
        $payload = $this->presenter->public($post);
        $payload['body'] = $this->bodyRenderer->render((string) ($payload['body'] ?? ''));
        $metadata = $this->seo->metadata($post, $this->seo->publicUrl($post));

        return view('content.show', ['content' => $payload, 'seo' => $metadata, 'structuredData' => $this->seo->structuredData($post, $metadata)]);
    }

    public function page(string $slug): View|RedirectResponse
    {
        try {
            $page = $this->content->publicPage($slug);
        } catch (ModelNotFoundException) {
            $target = $this->content->publicPageRedirectTarget($slug);
            abort_unless($target, 404);

            return redirect('/pages/'.rawurlencode($target), 301);
        }
        $payload = $this->presenter->public($page);
        $payload['body'] = $this->bodyRenderer->render((string) ($payload['body'] ?? ''));
        $metadata = $this->seo->metadata($page, $this->seo->publicUrl($page));

        return view('content.show', ['content' => $payload, 'seo' => $metadata, 'structuredData' => $this->seo->structuredData($page, $metadata)]);
    }
}
