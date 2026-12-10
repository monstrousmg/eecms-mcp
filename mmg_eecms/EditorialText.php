<?php

namespace MMG\ExpressionEngineMcp;

final class EditorialText
{
    private const ELEMENTS = [
        'a', 'p', 'br', 'strong', 'em', 'b', 'i', 'ul', 'ol', 'li', 'blockquote',
        'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'sub', 'sup', 'hr',
    ];

    public static function check(string $value, bool $rich = false): string
    {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (strpbrk($decoded, '{}') !== false || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $decoded)) {
            throw new \DomainException('Editorial text cannot contain template delimiters or control characters.');
        }
        if (strpos($value, '<') === false && strpos($decoded, '<') === false) {
            return $value;
        }
        if (!$rich) {
            throw new \DomainException('Use plain text for this field.');
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!doctype html><html><head><meta charset="UTF-8"></head><body>' . $value . '</body></html>';
        if (!$document->loadHTML($wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->getElementsByTagName('head')->item(0)->childNodes->length !== 1) {
            throw new \DomainException('The rich text could not be parsed as a supported HTML fragment.');
        }
        $body = $document->getElementsByTagName('body')->item(0);
        if (!$body) {
            throw new \DomainException('The rich text is missing a content fragment.');
        }
        $normalized = '';
        foreach ($body->childNodes as $node) {
            self::checkNode($node);
            $normalized .= $document->saveHTML($node);
        }
        return $normalized;
    }

    private static function checkNode(\DOMNode $node): void
    {
        if ($node instanceof \DOMText) {
            if (strpos($node->nodeValue, '<') !== false || strpbrk($node->nodeValue, '{}') !== false) {
                throw new \DomainException('Rich text cannot contain escaped markup or template delimiters.');
            }
            return;
        }
        if (!$node instanceof \DOMElement || !in_array($node->tagName, self::ELEMENTS, true)) {
            throw new \DomainException('The rich text contains an unsupported element.');
        }
        foreach ($node->attributes as $attribute) {
            if ($node->tagName !== 'a' || $attribute->name !== 'href'
                || !preg_match('~\A(?:https?://[^\s<>]+|mailto:[^\s<>]+|tel:[+0-9(). -]+|/(?![/\\\\])[^\s<>]*)\z~i', $attribute->value)
                || strpbrk($attribute->value, "{}\\") !== false
                || preg_match('/[\x00-\x1F\x7F]/', $attribute->value)) {
                throw new \DomainException('The rich text contains an unsupported attribute or link.');
            }
        }
        foreach ($node->childNodes as $child) {
            self::checkNode($child);
        }
    }
}
