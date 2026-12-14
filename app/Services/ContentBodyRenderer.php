<?php

namespace App\Services;

use App\Models\Gallery;
use DOMDocument;
use DOMElement;

class ContentBodyRenderer
{
    public function render(string $html): string
    {
        if ($html === '' || ! class_exists(DOMDocument::class)) {
            return $html;
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            if (! $document->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET)) {
                return $html;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $document->getElementsByTagName('div')->item(0);
        if (! $root) {
            return $html;
        }
        foreach (iterator_to_array($root->getElementsByTagName('figure')) as $figure) {
            if (! $figure instanceof DOMElement || ! $figure->hasAttribute('data-gallery-id')) {
                continue;
            }
            $gallery = Gallery::with('items.media')->find($figure->getAttribute('data-gallery-id'));
            if (! $gallery) {
                $figure->parentNode?->removeChild($figure);

                continue;
            }
            $items = $gallery->items->filter(fn ($item): bool => $item->media && $item->media->visibility === 'public' && str_starts_with($item->media->mime_type, 'image/'));
            if ($items->isEmpty()) {
                $figure->parentNode?->removeChild($figure);

                continue;
            }
            $fragment = $document->createDocumentFragment();
            $fragment->appendXML($this->galleryMarkup($gallery, $items->all()));
            $figure->parentNode?->replaceChild($fragment, $figure);
        }
        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        return trim($result);
    }

    private function galleryMarkup(Gallery $gallery, array $items): string
    {
        $mode = $gallery->display_mode === 'slider' ? 'slider' : 'grid';
        $columns = max(1, min(8, (int) $gallery->columns));
        $html = '<section class="cms-gallery cms-gallery-'.$mode.'" data-gallery-output="'.$mode.'" style="--gallery-columns:'.$columns.'" aria-label="'.e($gallery->title).'">';
        $html .= '<h2 class="cms-gallery-title">'.e($gallery->title).'</h2>';
        if ($gallery->description) {
            $html .= '<p class="cms-gallery-description">'.e($gallery->description).'</p>';
        }
        $html .= '<div class="cms-gallery-items">';
        foreach ($items as $item) {
            $media = $item->media;
            $src = route('media.public', ['media' => $media->id]);
            $alt = $item->alt_text ?: ($media->alt_text ?: $item->title ?: $media->title ?: $media->original_name);
            $image = '<img src="'.e($src).'" alt="'.e($alt).'" loading="lazy" />';
            $html .= '<figure class="cms-gallery-item">'.($gallery->lightbox ? '<a href="'.e($src).'" data-gallery-lightbox="true">'.$image.'</a>' : $image);
            if ($item->title || $item->description) {
                $html .= '<figcaption>'.e($item->title ?: $item->description).'</figcaption>';
            }
            $html .= '</figure>';
        }
        $html .= '</div></section>';

        return $html;
    }
}
