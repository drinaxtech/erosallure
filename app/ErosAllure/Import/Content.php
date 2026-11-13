<?php

namespace App\ErosAllure\Import;

use DOMDocument;
use DOMElement;
use DOMNode;

class Content
{
    /**
     * Preserve simple description markup while discarding executable content and remote links.
     */
    public function sanitize(?string $html): string
    {
        $document = $this->document($html ?? '');
        $this->clean($document->getElementsByTagName('body')->item(0));
        $body = $document->getElementsByTagName('body')->item(0);

        return implode('', array_map(fn ($node) => $document->saveHTML($node), iterator_to_array($body->childNodes)));
    }

    /**
     * Collect validated image URLs in their original order.
     */
    public function images(string $html): array
    {
        $urls = [];

        foreach ($this->document($html)->getElementsByTagName('img') as $image) {
            if ($url = ImageFetcher::url($image->getAttribute('src'))) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * Replace remote media with successfully imported local files.
     */
    public function localize(string $html, array $urls): string
    {
        $document = $this->document($this->sanitize($html));

        foreach (iterator_to_array($document->getElementsByTagName('img')) as $image) {
            $remote = $image->getAttribute('src');

            if (isset($urls[$remote])) {
                $image->setAttribute('src', $urls[$remote]);
            } else {
                $image->parentNode->removeChild($image);
            }
        }

        $body = $document->getElementsByTagName('body')->item(0);

        return implode('', array_map(fn ($node) => $document->saveHTML($node), iterator_to_array($body->childNodes)));
    }

    /**
     * Render a consistent description from structured, escaped facts.
     */
    public function template(array $data): string
    {
        $html = '<h2>'.e($data['name']).'</h2><p>'.e($data['overview'] ?? strip_tags($data['short_description'] ?? '')).'</p>';

        foreach (['features' => 'Features', 'specifications' => 'Specifications', 'care' => 'Care and use', 'included' => 'What is included'] as $key => $label) {
            if (empty($data[$key])) {
                continue;
            }

            $html .= '<h3>'.$label.'</h3><ul>';

            foreach ($data[$key] as $name => $value) {
                $html .= '<li>'.e(is_string($name) ? $name.': '.$value : $value).'</li>';
            }

            $html .= '</ul>';
        }

        return str_replace('—', ',', $html);
    }

    /**
     * Parse a bounded HTML fragment without loading external resources.
     */
    protected function document(string $html): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    /**
     * Allow only inert formatting and approved image sources.
     */
    protected function clean(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                if ($child->nodeType !== XML_TEXT_NODE) {
                    $node->removeChild($child);
                }

                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'template'], true)) {
                $node->removeChild($child);

                continue;
            }

            $this->clean($child);

            if (! in_array($tag, ['p', 'br', 'div', 'span', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'img'], true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }

                $node->removeChild($child);

                continue;
            }

            $source = $child->getAttribute('src') ?: $child->getAttribute('data-src');
            $alt = mb_substr($child->getAttribute('alt'), 0, 200);

            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->name);
            }

            if ($tag === 'img') {
                if (! $url = ImageFetcher::url($source)) {
                    $node->removeChild($child);

                    continue;
                }

                $child->setAttribute('src', $url);
                $child->setAttribute('alt', $alt);
                $child->setAttribute('loading', 'lazy');
            }
        }
    }
}
