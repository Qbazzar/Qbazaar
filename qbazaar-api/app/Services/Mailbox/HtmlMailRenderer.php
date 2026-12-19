<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Turns untrusted email HTML into a self-contained document for a sandboxed
 * iframe. Two layers: the markup is stripped of anything executable, and the
 * document carries a CSP that refuses scripts and, unless images are asked
 * for, every remote request. Either layer alone would be enough to stop a
 * script; both are kept so one mistake is not a breach.
 */
class HtmlMailRenderer
{
    private const array DROPPED = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'meta', 'link', 'base', 'noscript', 'template', 'svg', 'math'];

    private const array URL_ATTRIBUTES = ['href', 'src', 'background', 'action', 'formaction', 'xlink:href'];

    public function render(?string $html, bool $showImages): string
    {
        $body = $this->clean($html ?? '', $showImages);

        return '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta http-equiv="Content-Security-Policy" content="' . $this->csp($showImages) . '">'
            . '<base target="_blank"><style>body{font-family:sans-serif;font-size:14px;margin:12px;word-break:break-word}img{max-width:100%;height:auto}</style>'
            . '</head><body>' . $body . '</body></html>';
    }

    /** True when the mail points at remote images, so the panel can offer to load them. */
    public function hasRemoteImages(?string $html): bool
    {
        return $html !== null && preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']?\s*(https?:)?\/\//i', $html) === 1;
    }

    private function csp(bool $showImages): string
    {
        $images = $showImages ? 'data: https:' : 'data:';

        return "default-src 'none'; img-src {$images}; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'";
    }

    private function clean(string $html, bool $showImages): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="mail-root">' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($doc);
        $this->dropElements($xpath);
        $this->cleanAttributes($xpath, $showImages);

        $root = $doc->getElementById('mail-root');

        return $root === null ? '' : $this->innerHtml($doc, $root);
    }

    private function dropElements(DOMXPath $xpath): void
    {
        foreach (self::DROPPED as $tag) {
            foreach (iterator_to_array($xpath->query('//' . $tag) ?: []) as $node) {
                if ($node instanceof DOMNode) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }
    }

    private function cleanAttributes(DOMXPath $xpath, bool $showImages): void
    {
        foreach ($xpath->query('//*') ?: [] as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }

            foreach (iterator_to_array($element->attributes) as $attribute) {
                if ($this->mustDrop($element, $attribute->nodeName, $attribute->nodeValue ?? '', $showImages)) {
                    $element->removeAttribute($attribute->nodeName);
                }
            }

            if ($element->tagName === 'a') {
                $element->setAttribute('rel', 'noopener noreferrer nofollow');
            }
        }
    }

    private function mustDrop(DOMElement $element, string $name, string $value, bool $showImages): bool
    {
        $name = strtolower($name);
        $compact = strtolower((string) preg_replace('/[\x00-\x20]+/', '', $value));

        return match (true) {
            str_starts_with($name, 'on'), $name === 'srcdoc' => true,
            $name === 'style' => str_contains($compact, 'expression(') || str_contains($compact, 'javascript:') || (! $showImages && str_contains($compact, 'url(')),
            $name === 'srcset' => ! $showImages,
            in_array($name, self::URL_ATTRIBUTES, true) => $this->badUrl($element, $compact, $showImages),
            default => false,
        };
    }

    private function badUrl(DOMElement $element, string $compact, bool $showImages): bool
    {
        if (preg_match('/^(javascript|vbscript|data):/', $compact) === 1) {
            // Inline images are fine; any other data: document is not.
            return preg_match('/^data:image\/(png|jpe?g|gif|webp);/', $compact) !== 1 || $element->tagName !== 'img';
        }

        $remote = preg_match('#^(https?:)?//#', $compact) === 1;

        return ! $showImages && $remote && ! in_array($element->tagName, ['a', 'area'], true);
    }

    private function innerHtml(DOMDocument $doc, DOMElement $root): string
    {
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}
