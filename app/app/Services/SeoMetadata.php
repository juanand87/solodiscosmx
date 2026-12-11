<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SeoMetadata {
    public static function url(string $path='/',array $query=[]): string {
        return rtrim(config('app.url'),'/').'/'.ltrim($path,'/').($query?'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986):'');
    }
    public function build(Request $r,array $data=[]): array {
        $title=null;$description='Encuentra CDs y vinilos y compara precios entre tiendas de México. Elige dónde comprar tu próximo disco con SoloDiscos.';
        $canonical=null;$index=false;$image=self::url('/images/vinyl-editorial.jpg');$graph=[];
        $route=$r->route()?->getName();$page=max(1,(int)$r->query('page',1));$query=[];
        if($route==='catalog'){
            $format=in_array($r->query('format'),['cd','vinyl'])?$r->query('format'):null;
            $title=match($format){'cd'=>'CDs en México: compara precios y tiendas | SoloDiscos','vinyl'=>'Vinilos en México: compara precios y tiendas | SoloDiscos',default=>'SoloDiscos | Compara precios de CDs y vinilos en México'};
            if($format)$query['format']=$format;if($page>1)$query['page']=$page;
            $description=$format==='cd'?'Compara precios de CDs nuevos y usados en tiendas de México. Explora álbumes y alternativas de compra en SoloDiscos.':($format==='vinyl'?'Encuentra vinilos nuevos y usados en tiendas de México. Compara precios del mismo álbum y revisa las alternativas de cada vendedor.':$description);
            $index=!$r->filled('q')&&!$r->filled('condition')&&!$r->filled('sort')&&(int)$r->query('per_page',25)===25;
            if($r->filled('format')&&!$format)$index=false;
            if(isset($data['publications'])&&$data['publications']->isEmpty()&&($page>1||$format))$index=false;
            if($index)$canonical=self::url('/',$query);
            if($page>1)$title='Página '.$page.' · '.$title;
        }elseif(in_array($route,['artists.index','artists.show','public-stores.index','public-stores.show'])){
            $isArtist=str_starts_with($route,'artists.');$isDirectory=str_ends_with($route,'.index');
            if($isDirectory){
                $path=$isArtist?'/artistas':'/tiendas-de-discos';
                $title=$isArtist?'Artistas en CD y vinilo: compara discos | SoloDiscos':'Tiendas de discos en México: CDs y vinilos | SoloDiscos';
                $description=$isArtist?'Explora artistas con CDs y vinilos disponibles en tiendas de México. Encuentra sus álbumes y compara precios, condición y alternativas de compra.':'Descubre las tiendas de discos que reúne SoloDiscos. Consulta sus catálogos de CDs y vinilos y compara las alternativas de cada álbum.';
                $index=!$r->filled('q')&&!$r->filled('format')&&!$r->filled('condition');
                if($isArtist&&isset($data['artists'])&&$data['artists']->isEmpty())$index=false;
                if(!$isArtist&&($r->filled('sort')||(isset($data['publicStores'])&&$data['publicStores']->isEmpty())))$index=false;
            }else{
                $path=$data['hubPath'];$name=$isArtist?$data['artistProfile']['name']:$data['publicStore']->name;
                $medium=match($r->query('format')){'cd'=>'CDs','vinyl'=>'vinilos',default=>'CDs y vinilos'};
                $suffix=': '.$medium.' | SoloDiscos';$title=Str::limit($name,72-mb_strlen($suffix),'…').$suffix;
                $total=$data['publications']->total();
                $description=$isArtist?'Encuentra '.$total.' discos y formatos de '.$name.' disponibles. Compara sus '.$medium.' entre tiendas de México y revisa precios, condición y edición.':'Explora '.$total.' discos y formatos disponibles de '.$name.'. Consulta sus '.$medium.' y compara cada álbum con las alternativas de otras tiendas en SoloDiscos.';
                $index=!$r->filled('q')&&!$r->filled('condition')&&!$r->filled('sort')&&$data['publications']->isNotEmpty();
                if($r->filled('format'))$query['format']=$r->query('format');
                if(!$isArtist&&$data['publicStore']->logo_url)$image=$data['publicStore']->logo_url;
            }
            if($page>1){$query['page']=$page;$title='Página '.$page.' · '.$title;}
            if($index){
                $canonical=self::url($path,$query);$items=[];
                foreach($data['publications']??[] as $i=>$publication)$items[]=['@type'=>'ListItem','position'=>($page-1)*25+$i+1,'name'=>$publication->album->artist.' — '.$publication->album->title.' · '.($publication->format==='cd'?'CD':'Vinilo'),'url'=>self::url(AlbumUrl::path($publication->album,$publication->format))];
                $graph[]=['@type'=>'CollectionPage','@id'=>$canonical.'#collection','name'=>$title,'url'=>$canonical,'description'=>$description,'mainEntity'=>['@type'=>'ItemList','itemListElement'=>$items]];
                $crumbs=[['@type'=>'ListItem','position'=>1,'name'=>'SoloDiscos','item'=>self::url()]];
                if(!$isDirectory)$crumbs[]=['@type'=>'ListItem','position'=>2,'name'=>$isArtist?'Artistas':'Tiendas de discos','item'=>self::url($isArtist?'/artistas':'/tiendas-de-discos')];
                $crumbs[]=['@type'=>'ListItem','position'=>count($crumbs)+1,'name'=>$isDirectory?($isArtist?'Artistas':'Tiendas de discos'):$name,'item'=>$canonical];
                $graph[]=['@type'=>'BreadcrumbList','itemListElement'=>$crumbs];
            }
        }elseif($route==='album' && ($album=$data['album']??null)){
            $format=$data['format']==='cd'?'CD':'Vinilo';$artist=preg_replace('/^\[(?:vinilo|cd)\]\s*/iu','',$album->artist);$name=trim($artist.' — '.$album->title);
            $suffix=' · '.$format.' | SoloDiscos';$title=Str::limit($name,72-mb_strlen($suffix),'…').$suffix;
            $stores=$album->offers->unique('store_id')->count();$mxn=$album->offers->where('currency','MXN');
            $description='Compara '.Str::limit($name,70,'…').' en '.$format.' en '.$stores.' '.($stores===1?'tienda':'tiendas').' de México.'.($mxn->isNotEmpty()?' Desde $'.number_format($mxn->min('price'),2,'.',',').' MXN.':'').' Revisa condición, edición y precio en cada tienda.';
            if($album->offers->isEmpty())$description='Consulta '.Str::limit($name,90,'…').' en '.$format.'. Actualmente sin ofertas disponibles. Revisa otros discos del artista y vuelve a consultar su disponibilidad en SoloDiscos.';
            $index=!$r->filled('condition')&&!$r->filled('currency')&&!$r->boolean('comparison');
            if($index)$canonical=self::url(AlbumUrl::path($album,$data['format']));
            $cover=$data['cover']??$album->offers->firstWhere('image','!=',null)?->image;if($cover)$image=$cover;
            if($index){
                $graph[]=['@type'=>'MusicAlbum','@id'=>$canonical.'#album','name'=>$album->title,'byArtist'=>['@type'=>'MusicGroup','name'=>$artist],'description'=>$description,'url'=>$canonical,'image'=>$image];
                if($product=app(ProductSeo::class)->build($album,$data['format'],$canonical,$image))$graph[]=$product;
            }
            if($index)$graph[]=['@type'=>'BreadcrumbList','itemListElement'=>[['@type'=>'ListItem','position'=>1,'name'=>'SoloDiscos','item'=>self::url()],['@type'=>'ListItem','position'=>2,'name'=>$artist,'item'=>self::url($data['artistPath']??app(CatalogDiscovery::class)->artistPath($album->artist))],['@type'=>'ListItem','position'=>3,'name'=>$album->title.' · '.$format,'item'=>$canonical]]];
        }elseif($route==='novelties'){
            $title='Novedades: CDs y vinilos de vuelta en stock | SoloDiscos';
            $description='Descubre discos que vuelven a estar disponibles en tiendas de México. Explora las últimas reposiciones de CDs y vinilos y compara precios.';
            $index=!$r->filled('q')&&!$r->filled('format')&&!$r->filled('condition');
            if($page>1){$query['page']=$page;$title='Página '.$page.' · '.$title;}
            if(isset($data['publications'])&&$data['publications']->isEmpty())$index=false;
            if($index)$canonical=self::url('/novedades',$query);
        }elseif($route==='discounts'){
            $title='Descuentos en CDs y vinilos en México | SoloDiscos';$description='Descubre discos cuyo precio ha bajado desde su primer registro en SoloDiscos. Compara descuentos por tienda y consulta el historial de precios.';
            $index=!$r->filled('q')&&!$r->filled('store_id')&&!$r->filled('format')&&!$r->filled('condition')&&(!$r->filled('sort')||$r->query('sort')==='percent');
            if($page>1){$query['page']=$page;$title='Página '.$page.' · '.$title;}
            if(isset($data['products'])&&$data['products']->isEmpty())$index=false;
            if($index)$canonical=self::url('/descuentos',$query);
        }elseif($route==='rankings'){
            $title='Top 10 tiendas de discos en México: compara precios | SoloDiscos';$description='Explora tiendas recomendadas de CDs y vinilos en México según sus precios en discos comparables. Consulta los productos y la metodología del ranking.';
            $index=!$r->filled('format')&&!$r->filled('condition')&&(!$r->filled('currency')||$r->query('currency')==='MXN');if($index)$canonical=self::url('/rankings');
        }elseif($route==='contact'){
            $title='Contacto | SoloDiscos';$description='Contacta a SoloDiscos para consultas, correcciones, privacidad y seguridad del sitio.';$index=true;$canonical=self::url('/contacto');
        }elseif($route==='policies.show'){
            $title=($data['policy']['title']??'Información').' | SoloDiscos';$description=$data['policy']['intro']??$description;$index=true;$canonical=self::url('/politicas/'.$r->route('policy'));
        }
        $public=$r->routeIs('catalog','novelties','album','discounts','rankings','contact','contact.send','policies.show','discounts.history','rankings.*','artists.*','public-stores.*');
        if($index){
            $graph[]=['@type'=>'Organization','@id'=>self::url().'#organization','name'=>'SoloDiscos','url'=>self::url(),'logo'=>['@type'=>'ImageObject','url'=>self::url('/images/solodiscos-logo.png'),'width'=>512,'height'=>512]];
            $graph[]=['@type'=>'WebSite','@id'=>self::url().'#website','name'=>'SoloDiscos','url'=>self::url(),'inLanguage'=>'es-MX','publisher'=>['@id'=>self::url().'#organization']];
        }
        return ['title'=>$title,'description'=>Str::limit(preg_replace('/\s+/u',' ',strip_tags($description)),165,'…'),'canonical'=>$canonical,'robots'=>$index?'index, follow, max-image-preview:large':($public?'noindex, follow':'noindex, nofollow'),'image'=>$image,'graph'=>$graph];
    }
}
