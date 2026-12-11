<?php
namespace App\Http\Controllers;
use App\Models\{Album,Offer,Store};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class CatalogController extends Controller {
    public function index(Request $r) {
        $settings=$r->validate(['per_page'=>'nullable|integer|in:25,50,100,250','page'=>'nullable|integer|min:1|max:100000']);
        $perPage=(int)($settings['per_page']??25);
        $filter=function($q) use($r) {
            $q->available();
            if (in_array($r->format,['cd','vinyl'])) $q->where('format',$r->format);
            if (in_array($r->condition,['new','used','unknown'])) $q->where('condition',$r->condition);
        };
        $query=Offer::select('album_id','format'); $filter($query);
        if ($r->filled('q')) $query->whereHas('album',fn($q)=>$q->where(fn($q)=>$q->where('title','like','%'.$r->string('q').'%')->orWhere('artist','like','%'.$r->string('q').'%')));
        $query->groupBy('album_id','format');
        if($r->input('sort')==='featured'){
            $artists=array_map('mb_strtolower',config('home_artists'));
            $query->whereHas('album',fn($q)=>$q->whereIn(DB::raw('LOWER(artist)'),$artists))
                ->havingRaw('COUNT(DISTINCT store_id) >= 3');

            $context=$r->only('q','format','condition');
            $saved=$r->session()->get('home.featured',[]);
            $picks=($saved['filters']??null)===$context?($saved['picks']??[]):[];
            if((int)$r->input('page',1)===1 || !$picks){
                $pool=(clone $query)->with('album:id,artist')->get();
                $lastIds=array_column($picks,'album_id');
                $choices=$pool->groupBy(fn($row)=>Str::slug($row->album->artist))->shuffle()->map(function($albums)use($lastIds){
                    $fresh=$albums->whereNotIn('album_id',$lastIds);
                    return ($fresh->isEmpty()?$albums:$fresh)->random();
                })->sortBy(fn($row)=>(int)in_array($row->album_id,$lastIds,true));
                $picks=$choices->take(5)->map(fn($row)=>$row->only(['album_id','format']))->values()->all();
                $r->session()->put('home.featured',['filters'=>$context,'picks'=>$picks]);
            }
            if($picks){
                $cases=[];
                $bindings=[];
                foreach($picks as $position=>$pick){
                    $cases[]="WHEN album_id = ? AND format = ? THEN $position";
                    array_push($bindings,$pick['album_id'],$pick['format']);
                }
                $query->orderByRaw('CASE '.implode(' ',$cases).' ELSE 5 END',$bindings);
            }
        }
        if ($r->input('format')==='cd' && !$r->filled('q') && $r->input('sort','stores')==='stores') {
            $this->prioritizeCdmania($query,$r);
        }
        if ($r->input('sort','stores')==='stores') $query->orderByRaw('COUNT(DISTINCT store_id) DESC');
        elseif ($r->sort==='recent') $query->orderByRaw('MAX(updated_at) DESC');
        $publications=$query->orderBy(Album::select('artist')->whereColumn('albums.id','offers.album_id')->limit(1))->orderBy('album_id')->orderBy('format')->paginate($perPage)->withQueryString();
        abort_if((int)$r->input('page',1)>1&&$publications->isEmpty(),404);
        $publications->load(['album.offers'=>function($q)use($filter){$q->with('store');$filter($q);}]);
        app(\App\Services\InitialPriceDiscounts::class)->attach($publications->getCollection()->flatMap(fn($publication)=>$publication->album->offers)->unique('id')->values());
        $landing=!$r->filled('q')&&!$r->filled('format')&&!$r->filled('condition')&&(int)$r->input('page',1)===1;
        $partnerStores=collect();
        if($landing){
            [$fixed,$others]=Store::where('active',true)->get(['id','name','logo_url','url'])->partition(
                fn($store)=>in_array(Str::slug($store->name),['cdmania','viniloteca'],true)
                    ||in_array(preg_replace('/^www\./','',parse_url($store->url,PHP_URL_HOST)??''),['cdmania.cl','viniloteca.cl'],true)
            );
            foreach($fixed as $store)$store->featured_link=true;
            $partnerStores=$fixed->concat($others->filter(fn($store)=>filled($store->logo_url))->shuffle()->take(max(0,7-$fixed->count())))->take(7)->shuffle();
        }
        // Only the landing banner uses this one cover; do not sort the whole catalogue by polling time.
        $bannerCovers=$landing?Offer::available()->where('format','cd')->whereNotNull('image')->orderByDesc('id')->limit(1)->get(['image','title']):collect();
        $featuredPublications=collect();
        if($landing){
            $featuredPublications=Offer::available()->select('album_id','format')->groupBy('album_id','format')
                ->havingRaw('COUNT(DISTINCT store_id) > 5')->inRandomOrder()->limit(10)->get();
            $featuredPublications->load(['album.offers'=>fn($q)=>$q->available()->with('store')]);
            app(\App\Services\InitialPriceDiscounts::class)->attach($featuredPublications->flatMap(fn($p)=>$p->album->offers)->unique('id')->values());
        }
        return view('catalog',compact('publications','partnerStores','bannerCovers','perPage','featuredPublications'));
    }
    private function prioritizeCdmania($query,Request $request): void {
        $storeIds=Store::where('active',true)->get(['id','url'])->filter(
            fn($store)=>strtolower(preg_replace('/^www\./i','',parse_url($store->url,PHP_URL_HOST)??''))==='cdmania.cl'
        )->pluck('id')->all();
        if (!$storeIds) return;
        $context=$request->only('format','condition');
        $saved=$request->session()->get('catalog.cdmania',[]);
        $picks=($saved['filters']??null)===$context?($saved['picks']??[]):[];
        if ((int)$request->input('page',1)===1 || !$picks) {
            // Both pools inherit stock, freshness, visibility and condition restrictions.
            $placeholders=implode(',',array_fill(0,count($storeIds),'?'));
            $promoted=(clone $query)->havingRaw("SUM(CASE WHEN store_id IN ($placeholders) THEN 1 ELSE 0 END) > 0",$storeIds)
                ->inRandomOrder()->limit(5)->pluck('album_id');
            $compared=(clone $query)->whereNotIn('album_id',$promoted)->havingRaw('COUNT(DISTINCT store_id) >= 2')
                ->orderByRaw('COUNT(DISTINCT store_id) DESC')->inRandomOrder()->limit(5)->pluck('album_id')->shuffle()->values();
            $picks=[];
            for($i=0;$i<max($promoted->count(),$compared->count());$i++) {
                if (isset($promoted[$i])) $picks[]=$promoted[$i];
                if (isset($compared[$i])) $picks[]=$compared[$i];
            }
            $request->session()->put('catalog.cdmania',['filters'=>$context,'picks'=>$picks]);
        }
        if (!$picks) return;
        $cases=[];
        foreach($picks as $position=>$albumId) $cases[]="WHEN album_id = ? THEN $position";
        $query->orderByRaw('CASE '.implode(' ',$cases).' ELSE '.count($picks).' END',$picks);
    }
    public function legacy(Request $r,Album $legacyAlbum,?string $format=null) {
        return $this->show($r,$legacyAlbum,$format,true);
    }
    public function show(Request $r,Album $album,?string $format=null,bool $legacy=false) {
        $format=$format==='vinilo'?'vinyl':$format;
        $filters=$r->validate(['condition'=>'nullable|in:new,used,unknown','currency'=>'nullable|in:MXN','comparison'=>'nullable|boolean','return_to'=>'nullable|string|max:4096']);
        $return=$filters['return_to']??'';
        $backUrl=preg_match('~^(?:/|/novedades|/artistas/[a-f0-9]{16}/[a-z0-9-]+|/tiendas-de-discos/[1-9][0-9]*/[a-z0-9-]+)(?:\?[^\r\n#]*)?(?:#catalogo)?$~D',$return)?$return:route('catalog').'#catalogo';
        $filter=function($q)use($filters){
            $q->available();
            if(!empty($filters['condition']))$q->where('condition',$filters['condition']);
            if(!empty($filters['currency']))$q->where('currency',$filters['currency']);
            if(!empty($filters['comparison']))$q->where('checked_at','>=',now()->subHours(\App\Services\PriceHistory::MAX_GAP_HOURS));
        };
        $formats=$album->offers()->discoverable()->distinct()->orderBy('format')->pluck('format');
        if($formats->isEmpty()||($format&&!$formats->contains($format))){
            if($target=app(\App\Services\ReviewedAlbumRedirect::class)->target($album,$format))return redirect()->to(\App\Services\SeoMetadata::url(\App\Services\AlbumUrl::path($target[0],$target[1]),$r->query()),301);
        }
        abort_if($formats->isEmpty(),404);
        if (!$format)$format=$formats->contains('vinyl')?'vinyl':$formats->first();
        abort_unless($formats->contains($format),404);
        $path=\App\Services\AlbumUrl::path($album,$format);
        if($legacy || '/'.$r->path()!==$path)return redirect()->to(\App\Services\SeoMetadata::url($path,$r->query()),301);
        $cover=$album->offers()->discoverable()->where('format',$format)->whereNotNull('image')->orderByDesc('checked_at')->value('image');
        $album->load(['offers'=>function($q)use($filter,$format){$filter($q);$q->where('format',$format)->with('store')->orderBy('price');}]);
        app(\App\Services\InitialPriceDiscounts::class)->attach($album->offers);
        app(\App\Services\EngagementTracker::class)->album($r,$album,$format);
        $discovery=app(\App\Services\CatalogDiscovery::class);$artistProfile=$discovery->artists()[$discovery->artistKey($album->artist)]??null;
        $artistPath=$artistProfile['path']??route('catalog',['q'=>$album->artist],false);$relatedAlbums=$discovery->related($album,$format);
        $ratings=DB::table('album_ratings')->where('album_id',$album->id)->selectRaw('count(*) as votes, avg(stars) as average')->first();
        $availabilityHistory=$album->offers->isEmpty() && !$r->filled('condition') && !$r->filled('currency') && !$r->boolean('comparison')
            ?app(\App\Services\AlbumAvailabilityHistory::class)->rows($album,$format):[];
        return view('album',compact('album','format','formats','backUrl','artistPath','relatedAlbums','cover','ratings','availabilityHistory'));
    }
    public function rate(Request $request,Album $album){
        $data=$request->validate(['stars'=>'required|integer|between:1,5']);
        abort_unless($album->offers()->discoverable()->exists(),404);
        $voter=$request->cookie('album_voter')?:hash_hmac('sha256','album-voter:'.$request->session()->getId(),config('app.key'));
        DB::table('album_ratings')->upsert([['album_id'=>$album->id,'voter'=>hash_hmac('sha256',$voter,config('app.key')),'stars'=>$data['stars']]],['album_id','voter'],['stars']);
        return back()->with('rating_saved',true)->cookie('album_voter',$voter,525600);
    }
}
