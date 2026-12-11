<?php
namespace App\Services;
use App\Models\{Album,Offer};
use Illuminate\Http\Request;
class MobileCatalogue {
    public function filter($query,Request $r,bool $store=true){
        $query->available()->where('currency','MXN');
        foreach(['format','condition'] as $key)if($r->filled($key))$query->where($key,$r->input($key));
        if($store&&$r->filled('store_id'))$query->where('store_id',$r->integer('store_id'));
        return $query;
    }
    public function listing(Request $r){
        $q=$this->filter(Offer::select('album_id','format'),$r);
        if($r->filled('q'))$q->whereHas('album',fn($a)=>$a->where(fn($a)=>$a->where('artist','like','%'.$r->input('q').'%')->orWhere('title','like','%'.$r->input('q').'%')));
        $q->groupBy('album_id','format');
        match($r->input('sort','stores')){'price'=>$q->orderByRaw('MIN(price) ASC'),'recent'=>$q->orderByRaw('MAX(created_at) DESC'),'artist'=>$q->orderBy(Album::select('artist')->whereColumn('albums.id','offers.album_id')->limit(1)),default=>$q->orderByRaw('COUNT(DISTINCT store_id) DESC')};
        $rows=$q->orderBy('album_id')->orderBy('format')->simplePaginate(20);
        $rows->load(['album.offers'=>function($q)use($r){$this->filter($q,$r,false)->with('store')->orderBy('price')->orderBy('id');}]);
        return ['items'=>$rows->getCollection()->map(fn($row)=>$this->card($row,$r->integer('store_id')))->values()->all(),'page'=>$rows->currentPage(),'has_more'=>$rows->hasMorePages()];
    }
    private function card($row,int $store=0):array {
        $offers=$row->album->offers->where('format',$row->format);$own=$store?$offers->where('store_id',$store):$offers;$first=$own->sortBy('price')->first();
        return ['id'=>$row->album_id,'key'=>$row->album_id.':'.$row->format,'artist'=>$row->album->artist,'title'=>$row->album->title,'identity_source_url'=>$row->album->identity_source_url,'format'=>$row->format,'price'=>round((float)$first->price,2),'image'=>$first->image,'stores'=>$offers->unique('store_id')->count()];
    }
    public function detail(Request $r,Album $album,string $format):array {
        $q=$this->filter($album->offers()->where('format',$format),$r,false)->with('store')->orderBy('price')->orderBy('store_id')->orderBy('id');$offers=$q->get()->unique('store_id')->values();
        abort_if($offers->isEmpty(),404);
        $album->setRelation('offers',$offers);$this->track($r,$album,$format);
        $best=round((float)$offers->first()->price,2);$threshold=$offers->get(2)?->price??$offers->last()->price;
        return ['id'=>$album->id,'key'=>$album->id.':'.$format,'artist'=>$album->artist,'title'=>$album->title,'identity_source_url'=>$album->identity_source_url,'format'=>$format,'price'=>$best,'image'=>$offers->firstWhere('image','!=',null)?->image,'stores'=>$offers->count(),'saving'=>round((float)$offers->max('price')-$best,2),'url'=>AlbumUrl::route([$album,$format]),
            'offers'=>$offers->map(fn($o)=>['id'=>$o->id,'store'=>$o->store->name,'logo'=>$o->store->logo_url,'price'=>round((float)$o->price,2),'condition'=>$o->condition,'best'=>round((float)$o->price,2)===$best,'difference'=>round((float)$o->price-$best,2),'recommended'=>$o->price<=$threshold,'url'=>route('offers.visit',[$o->id,'utm_source'=>'solodiscos_app']),'history_url'=>route('discounts.history',$o->id)])->all()];
    }
    private function track(Request $r,Album $album,string $format):void {
        $client=$r->header('X-SoloDiscos-Client','');if(!preg_match('/^[a-f0-9-]{36}$/D',$client))return;
        // Daily random client token is used solely for the existing aggregate deduplication, not account identity.
        $session=new \Illuminate\Session\Store('mobile_metrics',new \Illuminate\Session\ArraySessionHandler(30));
        $session->setId(substr(hash_hmac('sha256',$client,config('app.key')),0,40));$r->setLaravelSession($session);
        app(EngagementTracker::class)->album($r,$album,$format);
    }
}
