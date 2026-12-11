<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

class MixupCatalog
{
    public const URL = 'https://www.mixup.com';
    public const COLLECTIONS = [['slug'=>'cd', 'name'=>'CD', 'format'=>'cd'], ['slug'=>'vinil', 'name'=>'Vinilo', 'format'=>'vinyl']];
    public const PAGE_SIZE = 100;
    public const POLICY_VERSION = 2;
    public const IMPORTED_REASON = 'Mixup: producto importado excluido del catálogo.';
    public const PENDING_ORIGIN_REASON = 'Mixup: pendiente de verificar que no sea importado.';
    private const MAX_RANGE = 99999999; // Centavos; the priced catalogue is checked against the department.

    public function __construct(private StoreClient $client) {}

    public static function origin(string $url): string
    {
        if (!preg_match('~^https?://(?:www\.)?mixup\.com/?$~iD', $url)) throw new RuntimeException('El conector Mixup solo admite https://www.mixup.com, sin secciones ni parámetros.');
        return self::URL;
    }

    private function rangePath(string $slug, int $low, int $high, ?string $brand = null): string
    {
        return '/category-1/'.$slug.($brand!==null?'/brand/'.rawurlencode($brand):'').'/price/'.number_format($low/100, 2, '.', '').':'.number_format($high/100, 2, '.', '');
    }

    private function fetch(string $path, array $query): array
    {
        return $this->request('/api/io/_v/api/intelligent-search/product_search'.$path,$query);
    }

    private function request(string $path, array $query): array
    {
        try {
            // Queue retries keep a failed request out of a long-running PHP worker.
            return $this->client->get(self::URL, $path, $query, false);
        } catch (\Throwable $error) {
            if(!self::isTransientError($error))throw $error;
            $message=$error->getMessage();
            preg_match('/\b(408|429|500|502|503|504)\b/', $message, $status);
            throw new MixupTemporaryException(isset($status[1])?'Mixup respondió temporalmente con HTTP '.$status[1].'.':'Mixup interrumpió la conexión temporalmente.', 0, $error);
        }
    }

    public static function isTransientError(\Throwable|string $error): bool
    {
        if($error instanceof \Illuminate\Http\Client\RequestException)return in_array($error->response->status(), [408,429,500,502,503,504], true);
        if($error instanceof \Illuminate\Http\Client\ConnectionException || $error instanceof \GuzzleHttp\Exception\ConnectException || $error instanceof MixupTemporaryException)return true;
        $message=is_string($error)?$error:$error->getMessage();
        return (bool)preg_match('/\bHTTP(?: request returned status code)?\s*:?[ ]*(?:408|429|500|502|503|504)\b|Error de conexión cURL:|^Mixup interrumpió la conexión temporalmente\./u', $message);
    }

    private function count(string $path): int
    {
        $data=$this->fetch($path, ['count'=>1, 'page'=>1]);
        $total=$data['recordsFiltered']??null;
        if (!is_int($total) || $total<0 || $total>200000) throw new RuntimeException('Total de Mixup inválido.');
        return $total;
    }

    /** One bounded planning step or one catalogue page per queue job. */
    public function page(string $base, int $collection, int $page, ?array $cursor = null): array
    {
        self::origin($base);
        $category=self::COLLECTIONS[$collection]??throw new RuntimeException('Departamento Mixup inválido.');
        $slug=$category['slug'];
        if (!$cursor) {
            $facets=$this->request('/api/io/_v/api/intelligent-search/facets/category-1/'.$slug, []);
            $brands=collect($facets['facets']??[])->firstWhere('key','brand')['values']??null;
            if(!is_array($brands) || !$brands)throw new RuntimeException('Mixup no informó las marcas para excluir importados.');
            $queue=[];$departmentTotal=0;$total=0;
            foreach($brands as $brand){
                if(self::importedText($brand['name']??''))continue;
                $value=$brand['value']??'';
                if(!is_string($value) || !preg_match('/^[a-z0-9-]+$/D',$value))throw new RuntimeException('Marca Mixup inválida.');
                $brandTotal=$this->count('/category-1/'.$slug.'/brand/'.$value);
                $priced=$this->count($this->rangePath($slug, 0, self::MAX_RANGE, $value));
                if($priced>$brandTotal || ($brandTotal>0 && $priced<$brandTotal*0.95))throw new RuntimeException('Los rangos de precio de Mixup no cubren el catálogo esperado. Se conservan las publicaciones ausentes.');
                $departmentTotal+=$brandTotal;$total+=$priced;
                if($priced)$queue[]=['low'=>0,'high'=>self::MAX_RANGE,'total'=>$priced,'offset'=>0,'brand'=>$value];
            }
            // Search also indexes records without a consultable price. They cannot
            // be published; keep their count visible instead of claiming to read them.
            $cursor=['policy_version'=>self::POLICY_VERSION,'total'=>$total, 'outside_price_range'=>$departmentTotal-$total, 'queue'=>$queue];
            if(!$queue)return ['products'=>[],'total'=>0,'page_count'=>1,'has_next'=>false,'category'=>$category['name'],'cursor'=>$cursor,'outside_price_range'=>0];
        }
        $node=array_shift($cursor['queue']);
        if (!$node) throw new RuntimeException('Avance de Mixup incompleto. Reinicia la extracción.');
        $products=[];
        if ($node['total']>5000 && !isset($node['take'])) {
            if ($node['low'] >= $node['high']) {
                // Intelligent Search permits 50 pages of 100. Read disjoint halves
                // from opposite ends when one price exceeds that window.
                if ($node['total']>10000) throw new RuntimeException('Mixup supera 10.000 productos al mismo precio. Se necesita subdividir ese segmento antes de completar el recorrido.');
                $left=$node+['take'=>(int)ceil($node['total']/2), 'order'=>'name:asc'];
                $right=$node+['take'=>(int)floor($node['total']/2), 'order'=>'name:desc'];
            } else {
                $mid=intdiv($node['low']+$node['high'], 2);
                if ($node['low']===0 && $node['high']===self::MAX_RANGE) $mid=100000;
                $left=['low'=>$node['low'], 'high'=>$mid, 'offset'=>0]+array_intersect_key($node,['brand'=>true]);
                $right=['low'=>$mid+1, 'high'=>$node['high'], 'offset'=>0]+array_intersect_key($node,['brand'=>true]);
                $left['total']=$this->count($this->rangePath($slug, $left['low'], $left['high'], $node['brand']??null));
                $right['total']=$this->count($this->rangePath($slug, $right['low'], $right['high'], $node['brand']??null));
                if ($left['total']+$right['total']!==$node['total']) throw new RuntimeException('Cambió el catálogo de Mixup al dividir los rangos. Se conservan las publicaciones ausentes.');
            }
            $cursor['queue']=array_merge(array_values(array_filter([$left, $right], fn($n)=>$n['total']>0)), $cursor['queue']);
        } elseif ($node['total']>0) {
            $path=$this->rangePath($slug, $node['low'], $node['high'], $node['brand']??null);
            $sourcePage=intdiv($node['offset'], self::PAGE_SIZE)+1;
            if ($sourcePage>50) throw new RuntimeException('Página Mixup fuera del límite público.');
            $data=$this->fetch($path, ['count'=>self::PAGE_SIZE, 'page'=>$sourcePage, 'sort'=>$node['order']??'name:asc']);
            if (($data['recordsFiltered']??null)!==$node['total']) throw new RuntimeException('Cambió el total de un rango de Mixup. Se conserva el avance para revisión.');
            $raw=$data['products']??null;
            $expected=min(self::PAGE_SIZE, $node['total']-$node['offset']);
            if (!is_array($raw) || !array_is_list($raw) || count($raw)!==$expected || ($data['pagination']['current']['index']??null)!==$sourcePage || ($data['pagination']['perPage']??null)!==self::PAGE_SIZE) throw new RuntimeException('Mixup entregó una página incompleta. Se conservan las publicaciones ausentes.');
            $limit=$node['take']??$node['total'];
            $raw=array_slice($raw, 0, min(self::PAGE_SIZE, $limit-$node['offset']));
            foreach ($raw as $product) foreach ($this->product($product, $category['format']) as $offer) $products[]=$offer;
            $node['offset']+=count($raw);
            if ($node['offset']<$limit) array_unshift($cursor['queue'], $node);
        }
        return ['products'=>$products, 'total'=>$cursor['total'], 'page_count'=>max(1, (int)ceil($cursor['total']/self::PAGE_SIZE)),
            'has_next'=>(bool)$cursor['queue'], 'category'=>$category['name'], 'cursor'=>$cursor, 'outside_price_range'=>$cursor['outside_price_range']??0];
    }

    public function product(array $p, string $departmentFormat): array
    {
        $title=$this->text($p['productName']??'');
        $productId=(string)($p['productId']??'');
        $url=(string)($p['link']??'');
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) $url=self::URL.$url;
        if (!ctype_digit($productId) || !$title || !preg_match('~^https://www\.mixup\.com/[^?#]+/p$~D', $url) || !is_array($p['items']??null) || !$p['items']) throw new RuntimeException('Producto Mixup sin identificador, título, enlace o variantes válidos.');
        $categories=$p['categories']??[];
        $expected=$departmentFormat==='cd'?'/Cd/':'/Vinil/';
        if (!in_array($expected, $categories, true)) throw new RuntimeException('Mixup devolvió un producto fuera del departamento consultado.');
        $artist=null; $album=null; $format=$departmentFormat;
        // The explicit middle marker protects hyphens in either artist or album.
        if (preg_match('/^(.+?)\s+[-–—]\s+\((cd|vinil|vinilo|vinyl|lp)\)\s+[-–—]\s+(.+)$/iu', $title, $m)) {
            $album=trim($m[1]); $artist=trim($m[3]); $format=strtolower($m[2])==='cd'?'cd':'vinyl';
        } elseif (preg_match('/^(.+)\s+(cd|vinil|vinilo|vinyl|lp)\s+[-–—]\s+((?:(?!\s+[-–—]\s+).)+)$/iu', $title, $m)) {
            $album=trim($m[1]); $artist=trim($m[3]); $format=strtolower($m[2])==='cd'?'cd':'vinyl';
        } else {
            $parts=preg_split('/\s+[-–—]\s+/u', $title);
            if(count($parts)===2 && !preg_match('/^(?:cds?|vinil|vinilo|vinyl|lp|mixup|importado)$/iu', trim($parts[1]))) {
                $album=trim($parts[0]); $artist=trim($parts[1]);
            }
        }
        $pending=!$artist || !$album;
        $origin=$this->originMetadata($p);
        $source=['origin_platform'=>'mixup', 'mixup_policy_version'=>self::POLICY_VERSION, 'brand'=>$this->text($p['brand']??''), 'origin'=>$origin,
            'product_id'=>$productId, 'categories'=>$categories, 'product_type'=>$format==='cd'?'CD':'Vinilo',
            'declared_primary_format'=>$format, 'declared_format_evidence'=>'Mixup: formato del título o departamento CD/Vinil.',
            'identity_pending'=>$pending, 'identity_evidence'=>$pending?'Mixup: título sin separación verificable de artista y álbum.':'Mixup: orden álbum-artista del título; formato del marcador explícito o departamento.',
            'attributes'=>['Estado: Nuevo'], 'reported_stock_quantity'=>null];
        $imported=self::isImported($source);
        if($imported)$source['catalog_exclusion']=self::IMPORTED_REASON;
        elseif($source['brand']==='' && !$origin)$source['catalog_exclusion']=self::PENDING_ORIGIN_REASON;
        if (!$pending) $source+=['artist'=>$artist, 'album'=>$album];
        $preorderDate=$p['esPreventa'][0]??null;
        foreach ($p['properties']??[] as $property) if (($property['originalName']??$property['name']??'')==='esPreventa' && !empty($property['values'])) $preorderDate=$property['values'][0];
        $preorder=!empty($preorderDate);
        foreach ($p['productClusters']??[] as $cluster) { $name=is_array($cluster)?($cluster['name']??''):$cluster; if (is_string($name) && preg_match('/\bpreventa\b/iu', $name)) $preorder=true; }
        $offers=[];
        foreach ($p['items'] as $item) {
            $id=(string)($item['itemId']??'');
            if (!ctype_digit($id)) throw new RuntimeException('Variante Mixup sin identificador.');
            $seller=null;
            foreach ($item['sellers']??[] as $candidate) if ((string)($candidate['sellerId']??'')==='1') $seller=$candidate;
            if (!$seller || !is_array($seller['commertialOffer']??null)) throw new RuntimeException('Mixup no informó la oferta del vendedor principal.');
            $o=$seller['commertialOffer'];
            $available=$o['IsAvailable']??null;
            // Intelligent Search uses a generic quantity as an availability flag.
            // It must never become a reported physical stock quantity.
            if(!is_bool($available) && ($quantity=app(StockQuantities::class)->integer($o['AvailableQuantity']??null))!==null)$available=$quantity>0;
            if (!is_bool($available)) throw new RuntimeException('Mixup no informó una disponibilidad verificable.');
            $ean=(string)($item['ean']??'');
            $barcode=preg_match('/^(?:\d{8}|\d{12,14})$/D', $ean)?$ean:null;
            $offers[]=['id'=>$id, 'title'=>$title, 'url'=>$url, 'image'=>$item['images'][0]['imageUrl']??null,
                'price'=>$o['Price']??null, 'currency'=>'MXN', 'availability'=>$available?($preorder?'preorder':'in_stock'):'out_of_stock',
                'metadata'=>($format==='cd'?'CD':'Vinilo').' Estado: Nuevo', 'description'=>(string)($p['description']??''),
                'source'=>$source+['sku'=>$id, 'barcode'=>$barcode, 'reported_price'=>$o['Price']??null, 'preorder_date'=>$preorderDate]];
        }
        return $offers;
    }

    public function availability(string $base, string $id): ?string
    {
        self::origin($base);
        if (!ctype_digit($id)) return null;
        $products=$this->client->get(self::URL, '/api/catalog_system/pub/products/search', ['fq'=>'skuId:'.$id, 'sc'=>2], false);
        foreach ($products as $p) {
            $format=in_array('/Cd/', $p['categories']??[], true)?'cd':'vinyl';
            foreach ($this->product($p, $format) as $offer) if ($offer['id']===$id) return $offer['availability'];
        }
        return null;
    }

    private function text(string $value): string
    {
        return Str::squish(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public static function importedText(string $text): bool
    {
        return (bool)preg_match('/\b(?:importad[oa]s?|imported|importacion)\b/',Str::lower(Str::ascii($text)));
    }

    public static function isImported(array $source): bool
    {
        foreach(array_merge([(string)($source['brand']??'')],(array)($source['origin']??[]),(array)($source['categories']??[])) as $value){
            if(is_string($value) && self::importedText($value))return true;
        }
        return false;
    }

    private function originMetadata(array $product): array
    {
        $origin=(array)($product['Origen']??[]);
        foreach($product['properties']??[] as $property)if(in_array(Str::lower(Str::ascii($property['originalName']??$property['name']??'')),['origen','origin'],true))$origin=array_merge($origin,(array)($property['values']??[]));
        return array_values(array_filter($origin,'is_string'));
    }
}
