<?php
namespace App\Services;

use Illuminate\Support\Str;

class SalvajeCatalog extends EmmaCatalog
{
    public const COLLECTIONS = ['preorder','casete','accesorios','accesorios-de-audio','accesorios-para-vinil','bocinas','tornamesas','mobiliario','cuadros','sintetizadores','controladores','consolas','eurorack','modular','playeras','tote-bags'];
    public const EXCLUDED = ['casete','accesorios','accesorios-de-audio','accesorios-para-vinil','bocinas','tornamesas','mobiliario','cuadros','sintetizadores','controladores','consolas','eurorack','modular','playeras','tote-bags'];

    public static function handles(string $url): bool
    {
        return in_array(strtolower(parse_url($url,PHP_URL_HOST)??''),['salvajemusicstore.com','www.salvajemusicstore.com'],true);
    }

    protected function label(): string { return 'Salvaje'; }
    protected function statePrefix(): string { return 'salvaje'; }
    protected function sourceKey(): string { return '_salvaje_collections'; }

    public function enrich(string $title,array $source,string $description=''): array
    {
        $source=app(MusiclabCatalog::class)->enrich($title,$source);
        $source['identity_evidence']=str_replace('Musiclab:','Salvaje:',$source['identity_evidence']);
        if(isset($source['catalog_exclusion']))$source['catalog_exclusion']=str_replace('Musiclab:','Salvaje:',$source['catalog_exclusion']);
        if(isset($source['album'])){
            $source['album']=trim(preg_replace('/\s*[\[(]\s*\d+\s*x\s*(?:lp|vinyl|vinilo)s?\s*[\])]\s*|\s+\d+\s*x\s*lp\s*$/iu',' ',$source['album']));
        }
        $collections=$source['salvaje_collections']??[];
        $plain=app(ProductDescription::class)->fromHtml(str_contains($description,'<')?$description:nl2br($description,false));
        $text=implode("\n",array_map(fn($line)=>Str::lower(Str::ascii($line)),preg_split('/\R/u',$plain)));
        $metadata=Str::lower(Str::ascii(implode(' ',array_merge([$source['product_type']??'',$source['variant_title']??'',$title],(array)($source['tags']??[])))));
        if(array_intersect($collections,self::EXCLUDED) || preg_match('/\b(?:cassettes?|casetes?|tapes?|bocinas?|speakers?|amplifiers?|amplificadores?|preamps?|synths?|synthesizers?|sintetizadores?|eurorack|muebles?|mobiliario|cuadros?|playeras?|beanie|tote bags?|cd box|cd player|reproductor(?:es)? de cd)\b/',$metadata)
            || preg_match('/(?:^|\n)\s*(?:ultra compact entry-level cd player|formato\s*:\s*cassette|(?:nuevo|usado)\s*[.:]\s*cassette)\b/',$text)){
            $source['catalog_exclusion']='Salvaje: cassette, equipo o accesorio fuera del catálogo de CDs y vinilos.';
        }
        if(preg_match('/(?:^|\n)\s*(?:formato|format)\s*:\s*(?:\d+\s*x?\s*)?(cd|compact disc|lp|vinil|vinilo|vinyl)\b/',$text,$m)){
            $source['declared_primary_format']=in_array($m[1],['cd','compact disc'],true)?'cd':'vinyl';
            $source['declared_format_evidence']='Salvaje: campo Formato de la descripción.';
        }
        $source['salvaje_preorder']=in_array('preorder',$collections,true) || (bool)preg_match('/(?:^|\n)\s*(?:pre[ -]?venta|pre[ -]?order)\b/',$text);
        return $source;
    }
}
