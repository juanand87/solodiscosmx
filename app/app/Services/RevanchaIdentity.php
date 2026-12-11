<?php

namespace App\Services;

use Illuminate\Support\Str;

class RevanchaIdentity
{
    public static function handles(string $url): bool
    {
        return in_array(strtolower(parse_url($url, PHP_URL_HOST) ?? ''), ['revanchadf.com', 'www.revanchadf.com'], true);
    }

    public function enrich(string $title, array $source): array
    {
        unset($source['artist'], $source['album']);
        $artist = $this->text($source['vendor'] ?? '');
        $album = $this->text($source['product_title'] ?? $title);
        $pending = $artist === '' || $album === '' || in_array(Str::lower($artist), ['revancha', 'revancha df', 'revanchadf.com'], true);
        $source['identity_pending'] = $pending;
        $source['identity_evidence'] = $pending
            ? 'Revancha: falta artista o título verificable en el catálogo.'
            : 'Revancha: artista de vendor y álbum del título original del producto Shopify.';
        if (!$pending) {
            $source['artist'] = $artist;
            $source['album'] = $album;
        }
        return $source;
    }

    private function text(string $value): string
    {
        return Str::squish(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
