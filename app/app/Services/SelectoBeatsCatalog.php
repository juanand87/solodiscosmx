<?php
namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

class SelectoBeatsCatalog extends EmmaCatalog
{
    public const COLLECTIONS = ['vinilos-usados','preventas'];
    public const PAGE_SIZE = 10;

    public static function handles(string $url): bool
    {
        return in_array(strtolower(parse_url($url,PHP_URL_HOST)??''),['selectobeats.mx','www.selectobeats.mx'],true);
    }

    protected function label(): string { return 'Selecto Beats'; }
    protected function statePrefix(): string { return 'selecto'; }
    protected function pageSize(): int { return self::PAGE_SIZE; }
    protected function sourceKey(): string { return '_selecto_collections'; }

    public function page(string $base,int $page,array $state): array
    {
        $batch=parent::page($base,$page,$state);
        if($batch['preparing'])return $batch;
        foreach($batch['products'] as &$product){
            if($this->giftCard($product)){$product['_selecto_gift_card']=true;continue;}
            $embedded=$this->detail($product['body_html']??'');
            if($embedded['disc_grade']!==null && $embedded['format']!==null){$product['_selecto_detail']=$embedded;continue;}
            // Grading is often in Shopify metafields, outside body_html/products.json.
            $handle=$product['handle']??'';
            if(!is_string($handle)||!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$handle))throw new RuntimeException('Selecto Beats no informó un enlace de producto válido.');
            $html=$this->request(fn()=>$this->client->html($base,'/products/'.$handle,[],false));
            $product['_selecto_detail']=$this->detail($html);
        }
        unset($product);
        return $batch;
    }

    public function detail(string $html): array
    {
        $plain=app(ProductDescription::class)->fromHtml($html);
        $position=mb_stripos($plain,'Condición del vinilo');
        if($position===false)$position=mb_stripos($plain,'Condicion del vinilo');
        $grading=$position===false?'':mb_substr($plain,$position,500);
        $detail=['disc_grade'=>null,'sleeve_grade'=>null,'format'=>null];
        foreach(['Disco'=>'disc_grade','Funda'=>'sleeve_grade'] as $label=>$key){
            if(preg_match('/\b'.$label.'\s*:\s*([^\n]+?)(?=\s+(?:Disco|Funda)\s*:|\n|$)/iu',$grading,$m))$detail[$key]=Str::squish($m[1]);
        }
        if(preg_match('/(?:^|\n)\s*Formato\s*:\s*([^\n]+)/iu',$plain,$m))$detail['format']=Str::squish($m[1]);
        return $detail;
    }

    public function enrich(string $title,array $source,string $description=''): array
    {
        // Share title cleanup, not Emma's condition/collection policy.
        $source=app(MusiclabCatalog::class)->enrich($title,$source);
        $source['identity_evidence']=str_replace('Musiclab:','Selecto Beats:',$source['identity_evidence']);
        if(isset($source['catalog_exclusion']))$source['catalog_exclusion']=str_replace('Musiclab:','Selecto Beats:',$source['catalog_exclusion']);
        if($this->giftCard(['title'=>$source['product_title']??$title,'product_type'=>$source['product_type']??'','gift_card'=>$source['selecto_gift_card']??false,'tags'=>$source['tags']??[]])){
            $source['catalog_exclusion']='Selecto Beats: tarjeta de regalo fuera del catálogo de CDs y vinilos.';
        }
        $plain=app(ProductDescription::class)->fromHtml(str_contains($description,'<')?$description:nl2br($description,false));
        $detail=$source['selecto_detail']??[];
        $body=$this->detail($description);
        $grade=$detail['disc_grade']??$body['disc_grade']??null;
        // Some body_html versions omit the accordion heading but retain the field.
        if(!$grade && preg_match('/(?:^|\n)\s*Disco\s*:\s*([^\n]+)/iu',$plain,$m))$grade=Str::squish($m[1]);
        $condition=$this->gradeCondition($grade);
        $collections=$source['selecto_collections']??[];
        $lines=implode("\n",array_map(fn($line)=>Str::lower(Str::ascii($line)),preg_split('/\R/u',$plain)));
        if($condition===null){
            $used=in_array('vinilos-usados',$collections,true) || preg_match('/(?:^|\n)\s*(?:estado|condicion)(?: del (?:disco|vinilo))?\s*:\s*(?:semi[ -]?nuev[oa]|usad[oa]|used)\b/',$lines);
            $new=preg_match('/(?:^|\n)\s*(?:estado|condicion)(?: del (?:disco|vinilo))?\s*:\s*(?:nuev[oa]|new|sellad[oa]|sealed)\b/',$lines);
            $condition=$used&&$new?'unknown':($used?'used':($new?'new':'unknown'));
        }
        $source['selecto_disc_grade']=$grade;
        $source['selecto_sleeve_grade']=$detail['sleeve_grade']??$body['sleeve_grade']??null;
        $source['selecto_condition']=$condition;
        $source['selecto_condition_evidence']=$this->gradeCondition($grade)!==null?'Selecto Beats: condición del disco; Mint (M) se clasifica como nuevo por política de SoloDiscos.':'Selecto Beats: colección/condición explícita; sin evidencia queda sin especificar.';
        $format=$detail['format']??$body['format']??'';
        $normalized=Str::lower(Str::ascii($format));
        if(preg_match('/\b(?:gift card|tarjeta de regalo)\b/',$normalized))$source['catalog_exclusion']='Selecto Beats: tarjeta de regalo fuera del catálogo.';
        elseif(preg_match('/\b(?:cassette|casete|dvd|blu[ -]?ray)\b/',$normalized))$source['catalog_exclusion']='Selecto Beats: formato fuera del catálogo de CDs y vinilos.';
        elseif(preg_match('/\b(?:vinilo|vinil|vinyl|lp)\b/',$normalized)){
            $source['declared_primary_format']='vinyl';$source['declared_format_evidence']='Selecto Beats: campo Formato de la ficha.';
        }elseif(preg_match('/\b(?:cd|compact disc)\b/',$normalized)){
            $source['declared_primary_format']='cd';$source['declared_format_evidence']='Selecto Beats: campo Formato de la ficha.';
        }
        $source['selecto_preorder']=in_array('preventas',$collections,true) || (bool)preg_match('/(?:^|\n)\s*(?:pre[ -]?venta|pre[ -]?order)\b/',$lines);
        return $source;
    }

    private function gradeCondition(?string $grade): ?string
    {
        if($grade===null)return null;
        $grade=Str::lower(Str::ascii(trim($grade)));
        if(preg_match('/^(?:near[ -]?mint\b|nm(?:[ +-]|$)|very good\b|vg(?:[ +-]|$)|good\b|g(?:[ +-]|$)|fair\b|poor\b)/',$grade))return 'used';
        if(preg_match('/^(?:mint\s*\(\s*m\s*\)|mint|m)(?:\s*[-,;]\s*(?:new|nuev[oa]|sellad[oa]|sealed))?\s*$/',$grade))return 'new';
        return null;
    }

    private function giftCard(array $product): bool
    {
        $tags=$product['tags']??[];
        $text=implode(' ',[$product['title']??'',$product['product_type']??'',is_array($tags)?implode(' ',$tags):$tags]);
        return ($product['gift_card']??false)===true || (bool)preg_match('/\b(?:gift[ -]?cards?|tarjetas? de regalo|certificados? de regalo)\b/iu',$text);
    }
}
