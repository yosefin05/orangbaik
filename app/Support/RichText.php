<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class RichText
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'ul', 'ol', 'li',
        'blockquote', 'h2', 'h3', 'h4', 'a', 'img', 'div', 'span',
    ];

    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math',
        'form', 'input', 'button', 'textarea', 'select', 'option',
        'video', 'audio', 'source', 'meta', 'link',
    ];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="rich-text-root">' . $html . '</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );

            $root = $document->getElementsByTagName('div')->item(0);
            if (!$root) {
                return '';
            }

            self::sanitizeChildren($root);

            $result = '';
            foreach ($root->childNodes as $child) {
                $result .= $document->saveHTML($child);
            }

            return $result;
        } catch (\Throwable) {
            // Fail closed: malformed rich text must never be rendered as raw HTML.
            return e(strip_tags($html));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if (!$node instanceof DOMElement) {
                if ($node->nodeType === XML_COMMENT_NODE || $node->nodeType === XML_PI_NODE) {
                    $parent->removeChild($node);
                }
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $parent->removeChild($node);
                continue;
            }

            if ($tag === 'font') {
                $span = $node->ownerDocument->createElement('span');
                $styles = [];
                $color = trim($node->getAttribute('color'));
                if (preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $color)) {
                    $styles[] = 'color: ' . strtolower($color);
                }
                $fontSizeMap = [
                    '1' => '10px',
                    '2' => '12px',
                    '3' => '15px',
                    '4' => '18px',
                    '5' => '22px',
                    '6' => '26px',
                    '7' => '30px',
                ];
                $fontSize = $fontSizeMap[$node->getAttribute('size')] ?? null;
                if ($fontSize) {
                    $styles[] = 'font-size: ' . $fontSize;
                }
                if ($styles) {
                    $span->setAttribute('style', implode('; ', $styles) . ';');
                }
                while ($node->firstChild) {
                    $span->appendChild($node->firstChild);
                }
                $node->parentNode?->replaceChild($span, $node);
                self::sanitizeChildren($span);
                continue;
            }

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                self::sanitizeChildren($node);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            self::sanitizeAttributes($node, $tag);
            self::sanitizeChildren($node);
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowed = match ($tag) {
            'a' => ['href', 'title', 'target'],
            'p', 'div', 'h2', 'h3', 'h4', 'li', 'blockquote', 'span' => ['style'],
            'img' => ['src', 'alt', 'title', 'width', 'height'],
            default => [],
        };

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            if (!in_array($name, $allowed, true)) {
                $element->removeAttributeNode($attribute);
            }
        }

        if ($element->hasAttribute('style')) {
            $safeStyles = [];
            foreach (explode(';', strtolower($element->getAttribute('style'))) as $declaration) {
                if (preg_match('/^\s*text-align\s*:\s*(left|center|right|justify)\s*$/i', trim($declaration), $match)
                    && in_array($tag, ['p', 'div', 'h2', 'h3', 'h4', 'li', 'blockquote'], true)) {
                    $safeStyles[] = 'text-align: ' . strtolower($match[1]);
                } elseif ($tag === 'span' && preg_match('/^\s*color\s*:\s*(#[0-9a-f]{3}(?:[0-9a-f]{3})?)\s*$/i', trim($declaration), $match)) {
                    $safeStyles[] = 'color: ' . strtolower($match[1]);
                } elseif ($tag === 'span' && preg_match('/^\s*font-size\s*:\s*(10|12|15|18|22|26|30)px\s*$/i', trim($declaration), $match)) {
                    $safeStyles[] = 'font-size: ' . $match[1] . 'px';
                }
            }

            if ($safeStyles) {
                $element->setAttribute('style', implode('; ', $safeStyles) . ';');
            } else {
                $element->removeAttribute('style');
            }
        }

        if ($tag === 'a' && $element->hasAttribute('href')) {
            $href = trim($element->getAttribute('href'));
            if (!self::isSafeLink($href)) {
                $element->removeAttribute('href');
            }

            if ($element->getAttribute('target') === '_blank') {
                $element->setAttribute('rel', 'noopener noreferrer');
            } else {
                $element->removeAttribute('target');
            }
        }

        if ($tag === 'img') {
            $src = trim($element->getAttribute('src'));
            if (!self::isSafeImageSource($src)) {
                $element->parentNode?->removeChild($element);
                return;
            }

            // Serve public-storage rich-text images through Laravel so display does
            // not depend on the public/storage symlink being present on the host.
            if (str_starts_with($src, '/storage/')) {
                $element->setAttribute('src', '/media/' . ltrim(substr($src, strlen('/storage/')), '/'));
            }

            foreach (['width', 'height'] as $dimension) {
                if ($element->hasAttribute($dimension)) {
                    $value = $element->getAttribute($dimension);
                    if (!preg_match('/^[0-9]{1,4}$/', $value)) {
                        $element->removeAttribute($dimension);
                    }
                }
            }
        }
    }

    private static function isSafeLink(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20]/', $url)) {
            return false;
        }

        if (str_starts_with($url, '/') || str_starts_with($url, '#')) {
            return !str_starts_with($url, '//');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }

    private static function isSafeImageSource(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20]/', $url)) {
            return false;
        }

        // Both paths are trusted application-owned public-disk routes.
        // /storage/ is canonical input from legacy/editor content; /media/ is
        // the normalized URL emitted by this sanitizer and must remain valid
        // on subsequent renders and edits (sanitization must be idempotent).
        if (str_starts_with($url, '/storage/') || str_starts_with($url, '/media/')) {
            return true;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }
}
