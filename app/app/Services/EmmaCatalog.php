<?php
namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

class EmmaCatalog extends MusiclabCatalog
{
    protected const TITLE_SEPARATOR = '/\s+[-\x{2013}\x{2014}]\s+/u';

    public const COLLECTIONS = ['catalogo','pre-owned','preventa','accesorios','bocinas','tornamesas'];

    public static function handles(string $url): bool
    {
        return in_array(strtolower(parse_url($url,PHP_URL_HOST)??''),['emmarecordstore.com','www.emmarecordstore.com'],true);
    }

    protected function label(): string { return 'Emma'; }
    protected function statePrefix(): string { return 'emma'; }
    protected function pageSize(): int { return 100; }
    protected function sourceKey(): string { return '_emma_collections'; }

    public function page(string $base,int $page,array $state): array
    {
        if(!static::handles($base))throw new RuntimeException('Dominio de '.$this->label().' inválido.');
        $prefix=$this->statePrefix();
        $phase=(int)($state[$prefix.'_phase']??0);
        if($phase<count(static::COLLECTIONS)){
            $slug=static::COLLECTIONS[$phase];$sourcePage=(int)($state[$prefix.'_collection_page']??1);
            if($sourcePage>200)throw new RuntimeException('Colección de '.$this->label().' demasiado extensa; requiere revisión.');
            $products=$this->get($base,'/collections/'.$slug.'/products.json',['limit'=>100,'page'=>$sourcePage]);
            foreach($products as $product){
                $id=(string)($product['id']??'');
                if(!ctype_digit($id) || isset($state[$prefix.'_membership'][$id][$slug]))throw new RuntimeException($this->label().' repitió productos en una colección. Se conserva el catálogo para revisión.');
                $state[$prefix.'_membership'][$id][$slug]=true;
            }
            if(count($products)<100){$state[$prefix.'_phase']=$phase+1;unset($state[$prefix.'_collection_page']);}
            else $state[$prefix.'_collection_page']=$sourcePage+1;
            return ['products'=>[],'state'=>$state,'preparing'=>true,'message'=>$this->label().': preparando condición y exclusiones. Colección '.($phase+1).' de '.count(static::COLLECTIONS).' ('.$slug.'), página '.$sourcePage.'. '.count($state[$prefix.'_membership']??[]).' productos revisados; la importación empieza al terminar esta preparación.'];
        }
        $products=$this->get($base,'/products.json',['limit'=>$this->pageSize(),'page'=>$page]);
        $freshProducts=[];$overlaps=0;
        foreach($products as $product){
            $id=(string)($product['id']??'');
            if(!ctype_digit($id))throw new RuntimeException($this->label().' entregó un producto sin identificador válido. Se conservan las publicaciones ausentes.');
            if(isset($state[$prefix.'_product_ids'][$id])){
                if($prefix!=='salvaje')throw new RuntimeException($this->label().' repitió productos entre páginas. Se conservan las publicaciones ausentes.');
                $overlaps++;continue;
            }
            $state[$prefix.'_product_ids'][$id]=true;
            $product[$this->sourceKey()]=array_keys($state[$prefix.'_membership'][$id]??[]);
            $freshProducts[]=$product;
        }
        if($products && !$freshProducts)throw new RuntimeException($this->label().' repitió una página completa sin productos nuevos. Se conservan las publicaciones ausentes.');
        if($overlaps)$state['pagination_overlaps']=(int)($state['pagination_overlaps']??0)+$overlaps;
        return ['products'=>$freshProducts,'state'=>$state,'preparing'=>false];
    }

    public function enrich(string $title,array $source,string $description=''): array
    {
        $source=parent::enrich($title,$source);
        if(isset($source['album']))$source['album']=trim(preg_replace('/\s+(?:limited\s+)?\d+\s*x\s*lp\s*$/iu','',$source['album']));
        $source['identity_evidence']=str_replace('Musiclab:','Emma:',$source['identity_evidence']);
        if(isset($source['catalog_exclusion']))$source['catalog_exclusion']=str_replace('Musiclab:','Emma:',$source['catalog_exclusion']);
        $collections=$source['emma_collections']??[];
        $plain=app(ProductDescription::class)->fromHtml(str_contains($description,'<')?$description:nl2br($description,false));
        $text=implode("\n",array_map(fn($line)=>Str::lower(Str::ascii($line)),preg_split('/\R/u',$plain)));
        $metadata=Str::lower(Str::ascii(implode(' ',array_merge([$source['product_type']??'',$source['variant_title']??''],(array)($source['tags']??[])))));
        if(array_intersect($collections,['accesorios','bocinas','tornamesas']) || preg_match('/\b(?:cassette|casete)s?\b/',$text) || preg_match('/\b(?:tapes?|bocinas?|speakers?|preamps?|amplificadores?)\b/',$metadata)){
            $source['catalog_exclusion']='Emma: cassette, accesorio o equipo de audio fuera del catálogo de CDs y vinilos.';
        }
        // The mixed "CDs & Cassettes" collection cannot identify a product's format.
        if(preg_match('/(?:^|\n)\s*(?:(?:formato\s*:\s*)|(?:(?:nuev[oa]|semi[ -]?nuev[oa]|usad[oa])\s*[.:,-]\s*))(?:\d+\s*)?(cd|compact disc|disco compacto|lp|vinil|vinilo|vinyl)\b/',$text,$m)){
            $source['declared_primary_format']=in_array($m[1],['cd','compact disc','disco compacto'],true)?'cd':'vinyl';
            $source['declared_format_evidence']='Emma: formato explícito en la descripción del producto.';
            // Exclusions were resolved above and always retain priority.
            if(empty($source['product_type']))$source['product_type']=$source['declared_primary_format']==='cd'?'CD':'Vinilo';
        }
        $used=in_array('pre-owned',$collections,true) || preg_match('/(?:^|\n)\s*(?:estado\s*:\s*)?(?:semi[ -]?nuev[oa]|usad[oa]|used|pre[ -]?owned)\b/',$text);
        $new=in_array('catalogo',$collections,true) || preg_match('/(?:^|\n)\s*(?:estado\s*:\s*)?(?:nuev[oa]|new|sellad[oa]|sealed)\b/',$text);
        $source['emma_condition']=$used&&$new?'unknown':($used?'used':($new?'new':'unknown'));
        $source['emma_condition_evidence']=$used&&$new?'Condición contradictoria: requiere revisión.':'Emma: colección y condición explícita del producto.';
        $source['emma_preorder']=in_array('preventa',$collections,true) || (bool)preg_match('/(?:^|\n)\s*(?:pre[ -]?venta|pre[ -]?order)\b/',$text);
        $original=$source['product_title']??$title;
        if(preg_match('/\b(?:soundtrack|original motion picture|original score|music from|music inspired|musica inspirada|banda sonora|tribute to|tributo a)\b/i',Str::ascii($original)) && !preg_match('/^(?:various artists|varios artistas|v\/?a)\s+[-–—]\s+/iu',$original)){
            // A movie title before the hyphen is not evidence of an artist.
            unset($source['artist'],$source['album']);$source['identity_pending']=true;
            $source['identity_evidence']='Emma: soundtrack o tributo sin artista verificable; requiere revisión.';
        }
        if(preg_match('/(?:^|\n)\s*(?:artista|artist|interprete)\s*:\s*([^\n]+)/iu',Str::ascii($plain),$match)){
            // Capture the original line to retain accents and proper spelling.
            foreach(preg_split('/\R/u',$plain) as $line)if(preg_match('/^\s*(?:artista|artist|int[eé]rprete)\s*:\s*(.+)$/iu',$line,$m)){
                $artist=Str::squish($m[1]);
                if($artist!==''){
                    $source['artist']=$artist;
                    $parts=preg_split('/\s+[-–—]\s+/u',$original,2);
                    $source['album']=($source['identity_pending']??false)?$original:($source['album']??($parts[1]??$original));
                    $source['identity_pending']=false;
                    $source['identity_evidence']='Emma: artista explícito en la ficha del producto.';
                }
                break;
            }
        }
        return $source;
    }
}
