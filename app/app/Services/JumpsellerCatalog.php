<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use RuntimeException;

class JumpsellerCatalog
{
    public const MISTICA_URL = 'https://misticavinilos.cl';
    public const COLLECTIONS = [
        ['path' => '/vinilos', 'name' => 'Vinilo'],
        ['path' => '/cd', 'name' => 'CD'],
    ];

    public function __construct(private StoreClient $client) {}

    public static function origin(string $base): string
    {
        if (preg_match('~^https?://(?:www\.)?vinilosbrieba\.cl/?$~iD', $base)) return 'https://www.vinilosbrieba.cl';
        return preg_match('~^https?://(?:www\.)?misticavinilos\.cl/?$~iD', $base)
            ? self::MISTICA_URL
            : rtrim($base, '/');
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return new DOMXPath($dom);
    }

    public function page(string $base, int $collection, int $page): array
    {
        $base = self::origin($base);
        $category = self::COLLECTIONS[$collection];
        $brieba = $base === 'https://www.vinilosbrieba.cl';
        if ($brieba) {
            $category = [
                ['path' => '/nuevos', 'name' => 'Vinilo', 'condition' => 'Nuevo'],
                ['path' => '/usados', 'name' => 'Vinilo', 'condition' => 'Usado'],
            ][$collection];
        }
        $source = $this->client->html($base, $category['path'], ['page' => $page]);
        $listing = $brieba ? $this->briebaListing($base, $source, $page) : $this->listing($base, $source, $page);
        $paths = array_map(fn ($product) => $this->productPath($base, $product['url']), $listing['products']);
        foreach ($this->client->productPages($base, $paths) as $index => $html) {
            $product = &$listing['products'][$index];
            $product += $this->parseDetail($html, $product['url']);
            if ($brieba) $product['condition'] = $category['condition'];
            $product['metadata'] = $category['name'].' '.$product['condition'];
            $product['source']['categories'] = [$category['name']];
            if ($brieba) $product['source']['categories'] = [$collection === 0 ? 'Vinilos Nuevos' : 'Vinilos Usados'];
            $product['source']['product_type'] = $category['name'];
        }
        unset($product);
        return $listing + ['category' => $category['name']];
    }

    private function briebaListing(string $base, string $html, int $page): array
    {
        $xpath = $this->xpath($html);
        $pager = '//div[@class="category-pager"]/div[@class="count"]/span';
        $current = trim($xpath->evaluate("string(($pager)[1])"));
        $last = trim($xpath->evaluate("string(($pager)[3])"));
        $cards = $xpath->query('//div[@data-productid]');
        if ($current !== (string)$page || !ctype_digit($last) || $page > (int)$last ||
            $cards->length < 1 || $cards->length > 12 || ($page < (int)$last && $cards->length !== 12)) {
            throw new RuntimeException('Paginación o listado incompleto en Vinilos Brieba.');
        }
        $products = [];
        foreach ($cards as $card) {
            $id = $card->getAttribute('data-productid');
            $url = $base.$xpath->evaluate('string(.//h4/a/@href)', $card);
            $this->productPath($base, $url);
            if (!ctype_digit($id) || isset($products[$id])) throw new RuntimeException('Identificador Brieba inválido o repetido.');
            $products[$id] = ['id' => $id, 'url' => $url];
        }
        return ['products' => array_values($products), 'page_count' => (int)$last, 'has_next' => $page < (int)$last];
    }

    public function listing(string $base, string $html, int $page): array
    {
        $xpath = $this->xpath($html);
        $text = $xpath->evaluate('string(//*[contains(concat(" ",normalize-space(@class)," ")," theme-filters__count ")])');
        if (!preg_match('/\b([\d.]+)\s*[-–]\s*([\d.]+)\s+de\s+([\d.]+)\s+productos?\b/iu', $text, $range)) {
            throw new RuntimeException('No se pudo verificar el total de la categoría Jumpseller.');
        }
        [$first, $last, $total] = array_map(fn ($value) => (int) str_replace('.', '', $value), array_slice($range, 1));
        $cards = $xpath->query('//article[@data-product-id and contains(concat(" ",normalize-space(@class)," ")," product-block ")]');
        if ($first !== ($page - 1) * 30 + 1 || $first > $last || $last !== min($page * 30, $total) || $cards->length !== $last - $first + 1 || $total > 20000) {
            throw new RuntimeException('Página de Jumpseller incompleta o repetida.');
        }
        $products = [];
        foreach ($cards as $card) {
            $id = $card->getAttribute('data-product-id');
            $path = $xpath->evaluate('string(.//a[contains(concat(" ",normalize-space(@class)," ")," product-block__name ")]/@href)', $card);
            if (!ctype_digit($id) || isset($products[$id])) {
                throw new RuntimeException('Identificador Jumpseller ausente o repetido.');
            }
            $url = str_starts_with($path, '/') ? rtrim($base, '/').$path : $path;
            $this->productPath($base, $url);
            $products[$id] = ['id' => $id, 'url' => $url];
        }
        return ['products' => array_values($products), 'total' => $total, 'has_next' => $last < $total];
    }

    private function productPath(string $base, string $url): string
    {
        if (!str_starts_with($url, rtrim($base, '/').'/')) {
            throw new RuntimeException('Enlace Jumpseller fuera del dominio de la tienda.');
        }
        $path = substr($url, strlen(rtrim($base, '/')));
        if (!preg_match('~^/[a-z0-9][a-z0-9._%/-]*$~iD', $path) || str_contains($path, '..')) {
            throw new RuntimeException('Enlace de producto Jumpseller inválido.');
        }
        return $path;
    }

    public function detail(string $base, string $url): array
    {
        $base = self::origin($base);
        return $this->parseDetail($this->client->html($base, $this->productPath($base, $url)), $url);
    }

    public function parseDetail(string $html, string $url): array
    {
        $xpath = $this->xpath($html);
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            $json = $script->textContent;
            $data = json_decode($json, true);
            if ($data === null && in_array(json_last_error(), [JSON_ERROR_CTRL_CHAR, JSON_ERROR_SYNTAX], true)) {
                // Track lists sometimes contain raw tabs or line breaks inside JSON strings.
                $json = str_replace(["\t", "\r", "\n"], " ", $json);
                $data = json_decode($json, true);
            }
            if ($data === null && json_last_error() === JSON_ERROR_SYNTAX) {
                // Some product descriptions contain a literal backslash such as "\música".
                // Consume valid escape pairs first so escaped quotes and backslashes survive.
                $json = preg_replace('~\\\\(?:["\\\\/bfnrt]|u[0-9a-fA-F]{4})(*SKIP)(*F)|\\\\~', '\\\\\\\\', $json);
                $data = json_decode($json, true);
            }
            if (!is_array($data)) continue;
            foreach ($data['@graph'] ?? (array_is_list($data) ? $data : [$data]) as $node) {
                if (!is_array($node) || ($node['@type'] ?? null) !== 'Product' || rtrim($node['url'] ?? '', '/') !== rtrim($url, '/')) continue;
                $offer = $node['offers'] ?? [];
                if (!in_array($offer['priceCurrency'] ?? null, ['MXN','CLP','USD','EUR'], true) || !is_numeric($offer['price'] ?? null) || empty($node['name'])) {
                    throw new RuntimeException('Ficha Jumpseller sin moneda admitida o con variantes sin verificar.');
                }
                $title = $node['name'];
                $description = $node['description'] ?? '';
                $status = match (basename($offer['availability'] ?? '')) {
                    'InStock', 'LimitedAvailability' => 'in_stock',
                    'OutOfStock', 'SoldOut', 'Discontinued' => 'out_of_stock',
                    'BackOrder' => 'backorder',
                    'PreOrder', 'PreSale' => 'preorder',
                    default => throw new RuntimeException('No se pudo confirmar la disponibilidad de la ficha Jumpseller.'),
                };
                if ($status === 'in_stock' && preg_match('/\b(?:preventa|pre[ -]?order)\b/iu', $title.' '.$url.' '.($node['category'] ?? ''))) {
                    $status = 'preorder';
                }
                $stock = json_decode($xpath->evaluate('string((//product-stock/script[@type="application/json"])[1])'), true);
                $stockInfo = $stock['info']['product'] ?? [];
                $quantity = ($stockInfo['stock_unlimited'] ?? true) === false && empty($stock['info']['variants'])
                    ? app(StockQuantities::class)->integer($stockInfo['stock'] ?? null) : null;
                if ($status === 'in_stock' && $quantity === 0) $status = 'out_of_stock';
                $parts = preg_split('/\s+[-–—]\s+/u', $title, 2);
                $source = [
                    'sku' => $node['sku'] ?? null,
                    'barcode' => $node['gtin13'] ?? $node['gtin12'] ?? $node['gtin'] ?? null,
                    'reported_stock_quantity' => $status === 'preorder' ? null : $quantity,
                ];
                if (count($parts) === 2 && ($artist = app(DiscogsMatcher::class)->artistName($parts[0])) !== '') {
                    $source += ['artist' => $artist, 'album' => $parts[1]];
                }
                $image = $node['image'] ?? null;
                return ['title' => $title, 'description' => $description, 'image' => is_array($image) ? ($image[0] ?? null) : $image,
                    'price' => $offer['price'], 'currency' => $offer['priceCurrency'], 'availability' => $status, 'source' => $source,
                    'condition' => match (basename($node['itemCondition'] ?? $offer['itemCondition'] ?? '')) {
                        'NewCondition' => 'Nuevo', 'UsedCondition' => 'Usado', default => '',
                    }];
            }
        }
        throw new RuntimeException('No se encontró la ficha estructurada del producto Jumpseller: '.$url);
    }
}
