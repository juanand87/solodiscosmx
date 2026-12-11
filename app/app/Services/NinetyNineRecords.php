<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Str;
use RuntimeException;

class NinetyNineRecords
{
    public static function handles(string $url): bool
    {
        return preg_replace('/^www\./i', '', strtolower(parse_url($url, PHP_URL_HOST) ?? '')) === '99-records.com';
    }

    public function enrich(string $title, array $source, string $description, string $url): array
    {
        unset($source['artist'], $source['album']);
        $source['identity_pending'] = true;
        $source['identity_evidence'] = '99 Records: artista pendiente de verificar';
        if (app(ProductClassifier::class)->classify($title, '', $description, $source)['excluded_reason']) {
            return $source;
        }
        $artists = [];
        foreach ($source['attributes'] ?? [] as $attribute) {
            if (is_string($attribute) && preg_match('/^(?:artista|artist|int[eé]rprete)\s*:\s*(.+)$/iu', trim($attribute), $match)) {
                $artists[] = $this->text($match[1]);
            }
        }
        $artists = array_values(array_unique(array_filter($artists)));
        if (count($artists) !== 1) {
            $parts = parse_url($url);
            if (!self::handles($url) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443) || !str_starts_with($parts['path'] ?? '', '/product/')) {
                throw new RuntimeException('99 Records: enlace de producto no reconocido; se conserva el catálogo anterior.');
            }
            // Ordinary public product page only. A 403 is propagated; no alternate endpoint or bypass.
            $html = app(StoreClient::class)->html('https://99-records.com', $parts['path']);
            $artists = $this->artistsFromHtml($html, $title);
        }
        if (count($artists) === 1) {
            $source['artist'] = $artists[0];
            $source['album'] = $title;
            $source['identity_pending'] = false;
            $source['identity_evidence'] = 'Artista explícito de 99 Records; el nombre del producto identifica el álbum';
        }
        return $source;
    }

    public function artistsFromHtml(string $html, string $title): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $summaries = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," summary ")]');
        foreach ($summaries as $summary) {
            $heading = $xpath->query('.//h1', $summary)->item(0);
            if (!$heading || Str::lower($this->text($heading->textContent)) !== Str::lower($this->text($title))) {
                continue;
            }
            $artists = [];
            foreach ($xpath->query('.//a[@href]', $summary) as $link) {
                $href = $link->getAttribute('href');
                $parts = parse_url($href);
                if ($parts === false || (isset($parts['scheme']) && !in_array($parts['scheme'],['http','https'],true)) || (isset($parts['host']) && !self::handles($href)) || !preg_match('~^/(?:artista|artist)/[^/]+/?$~', $parts['path'] ?? '')) {
                    continue;
                }
                $name = $this->text($link->textContent);
                if ($name !== '') { $artists[] = $name; }
            }
            return array_values(array_unique($artists));
        }
        return [];
    }

    private function text(string $value): string
    {
        return Str::squish(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
