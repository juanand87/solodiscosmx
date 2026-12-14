<?php
namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

class MusiclabCatalog
{
    public const EXCLUDED_COLLECTIONS = ['cassettes','accesorios','tornamesas-y-accesorios'];

    protected const TITLE_SEPARATOR = '/\s+[-\x{2013}\x{2014}:]\s+/u';

    public function __construct(protected StoreClient $client) {}

    public static function handles(string $url): bool
    {
        return in_array(strtolower(parse_url($url,PHP_URL_HOST)??''),['musiclab.mx','www.musiclab.mx'],true);
    }

    public function page(string $base, int $page, array $state): array
    {
        if(!self::handles($base))throw new RuntimeException('Dominio Musiclab inválido.');
        $phase=(int)($state['musiclab_phase']??0);
        if($phase<count(self::EXCLUDED_COLLECTIONS)){
            $slug=self::EXCLUDED_COLLECTIONS[$phase];
            $sourcePage=(int)($state['musiclab_exclusion_page']??1);
            if($sourcePage>20)throw new RuntimeException('Colección de exclusión Musiclab demasiado extensa; requiere revisión.');
            $products=$this->get($base,'/collections/'.$slug.'/products.json',['limit'=>100,'page'=>$sourcePage]);
            foreach($products as $product){
                $id=(string)($product['id']??'');
                if(!ctype_digit($id) || ($state['musiclab_excluded_ids'][$id]??null)===$slug)throw new RuntimeException('Musiclab entregó identificadores inválidos o repetidos en las colecciones de exclusión.');
                $state['musiclab_excluded_ids'][$id]=$slug;
            }
            if(count($products)<100){$state['musiclab_phase']=$phase+1;unset($state['musiclab_exclusion_page']);}
            else $state['musiclab_exclusion_page']=$sourcePage+1;
            return ['products'=>[],'state'=>$state,'preparing'=>true,'message'=>'Musiclab: verificando exclusiones de '.$slug.'.'];
        }
        $products=$this->get($base,'/products.json',['limit'=>100,'page'=>$page]);
        foreach($products as &$product){
            $id=(string)($product['id']??'');
            if(!ctype_digit($id) || isset($state['musiclab_product_ids'][$id]))throw new RuntimeException('Musiclab repitió productos entre páginas. Se conservan las publicaciones ausentes.');
            $state['musiclab_product_ids'][$id]=true;
            $product['_musiclab_exclusion']=$state['musiclab_excluded_ids'][$id]??null;
        }
        unset($product);
        return ['products'=>$products,'state'=>$state,'preparing'=>false];
    }

    protected function get(string $base,string $path,array $query): array
    {
        $data=$this->request(fn()=>$this->client->get($base,$path,$query,false));
        $products=$data['products']??null;
        if(!is_array($products)||!array_is_list($products)||count($products)>100)throw new RuntimeException($this->label().' no entregó una página válida de productos.');
        return $products;
    }

    protected function request(callable $request): mixed
    {
        try{return $request();}
        catch(\Throwable $error){
            $http=$error instanceof \Illuminate\Http\Client\RequestException;
            $limited=$http?$error->response->status()===429:(bool)preg_match('/\bHTTP(?: request returned status code)?\s*:?[ ]*429\b/',$error->getMessage());
            if(!$limited)throw $error;
            $header=$http?$error->response->header('Retry-After'):null;
            $seconds=is_string($header)&&ctype_digit($header)?(int)$header:(is_string($header)&&strtotime($header)!==false?strtotime($header)-time():60);
            throw new MusiclabRateLimit(max(60,$seconds),$error);
        }
    }

    protected function label(): string { return 'Musiclab'; }

    public function enrich(string $title,array $source): array
    {
        $original=html_entity_decode($source['product_title']??$title,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $parts=preg_split(static::TITLE_SEPARATOR,$original,2);
        unset($source['artist'],$source['album']);
        $source['identity_pending']=count($parts)!==2;
        $source['identity_evidence']='Musiclab: artista y álbum separados en el título original; no se infieren correcciones ortográficas.';
        if(count($parts)===2){
            $artist=Str::squish(html_entity_decode($parts[0],ENT_QUOTES|ENT_HTML5,'UTF-8'));
            $album=html_entity_decode($parts[1],ENT_QUOTES|ENT_HTML5,'UTF-8');
            // Remove only presentation notes with explicit edition/format wording.
            $album=preg_replace('/\s*\((?=[^)]*\b(?:vinyl|vinilo|colour|color|splatter|edition|anniversary|picture disc)\b)[^)]*\)/iu','',$album);
            $album=app(ProductNormalizer::class)->albumTitle($album);
            $source['identity_pending']=$artist===''||$album==='';
            if(!$source['identity_pending'])$source+=['artist'=>$artist,'album'=>$album];
        }
        $texts=[$source['musiclab_exclusion_collection']??'', $source['product_type']??'', $source['variant_title']??'', $title];
        foreach((array)($source['tags']??[]) as $tag)if(is_string($tag))$texts[]=$tag;
        $context=Str::lower(Str::ascii(implode(' ',$texts)));
        if(preg_match('/\b(?:cassettes?|casetes?|accesorios?|accessor(?:y|ies)|tornamesas?|turntables?|outer sleeves?|inner sleeves?|record sleeves?|fundas?|slipmats?|stylus|cartridges?|agujas?)\b/',$context)){
            $source['catalog_exclusion']='Musiclab: cassette, tornamesa o accesorio fuera del catálogo de CDs y vinilos.';
        }
        return $source;
    }
}
