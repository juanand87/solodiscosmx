<?php
namespace App\Http\Controllers;
use App\Models\{Album,Store};
use App\Services\{MobileCatalogue,CatalogDiscovery,InitialPriceDiscounts,AiDiscSearch};
use Illuminate\Http\Request;
class MobileApiController extends Controller {
    public function config(){return response()->json(['name'=>'SoloDiscos','currency'=>'MXN','chat_enabled'=>app(AiDiscSearch::class)->ready(),'privacy_url'=>route('policies.show','privacidad'),'terms_url'=>route('policies.show','compras'),'contact_url'=>route('contact')]);}
    private function filters(Request $r):void {$r->validate(['q'=>'nullable|string|max:150','page'=>'nullable|integer|min:1|max:100000','format'=>'nullable|in:cd,vinyl','condition'=>'nullable|in:new,used,unknown','store_id'=>'nullable|integer|min:1','sort'=>'nullable|in:stores,price,recent,artist']);}
    public function catalog(Request $r,MobileCatalogue $catalog){$this->filters($r);if($r->filled('store_id'))abort_unless(Store::whereKey($r->integer('store_id'))->where('active',true)->exists(),404);return response()->json($catalog->listing($r));}
    public function album(Request $r,Album $album,string $format,MobileCatalogue $catalog){$this->filters($r);return response()->json($catalog->detail($r,$album,$format))->header('Cache-Control','no-store');}
    public function stores(CatalogDiscovery $d){return response()->json(['items'=>$d->stores(false)->map(fn($s)=>['id'=>$s->id,'name'=>$s->name,'logo'=>$s->logo_url,'cd'=>$s->cd_count,'vinyl'=>$s->vinyl_count,'url'=>url($d->storePath($s))])->values()->all()]);}
    public function discounts(Request $r,InitialPriceDiscounts $discounts){
        $this->filters($r);$q=$discounts->query()->whereColumn('o.price','<','initial.price');
        foreach(['format','condition','store_id'] as $key)if($r->filled($key))$q->where('o.'.$key,$r->input($key));
        if($r->filled('q'))$q->where(fn($q)=>$q->where('a.artist','like','%'.$r->input('q').'%')->orWhere('a.title','like','%'.$r->input('q').'%'));
        $rows=$q->orderByRaw('drop_percent DESC')->orderBy('o.id')->simplePaginate(20);
        return response()->json(['items'=>$rows->getCollection()->map(fn($o)=>['id'=>$o->album_id,'offer_id'=>$o->id,'key'=>$o->id.':discount','artist'=>$o->artist,'title'=>$o->album_title,'format'=>$o->format,'price'=>round((float)$o->price,2),'image'=>$o->image,'store'=>$o->store_name,'initial_price'=>round((float)$o->initial_price,2),'percent'=>round($o->drop_percent,1),'url'=>route('offers.visit',[$o->id,'utm_source'=>'solodiscos_app']),'history_url'=>route('discounts.history',$o->id)])->all(),'page'=>$rows->currentPage(),'has_more'=>$rows->hasMorePages()]);
    }
    public function chat(Request $r,AiDiscSearch $search){
        $r->validate(['conversation'=>'nullable|string|max:20000']);$state=[];
        if($r->filled('conversation')&&!$r->boolean('reset')){
            try{$state=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($r->input('conversation')),true,512,JSON_THROW_ON_ERROR);if(!is_array($state))throw new \RuntimeException;}
            catch(\Throwable $e){return response()->json(['message'=>'La conversación venció. Inicia una nueva búsqueda.'],422);}
        }
        $session=new \Illuminate\Session\Store('mobile_chat',new \Illuminate\Session\ArraySessionHandler(30));$session->put('disc_chat',$state);$r->setLaravelSession($session);
        $response=app(AiChatController::class)->ask($r,$search);
        if($response->getStatusCode()===200){$payload=$response->getData(true);$payload['conversation']=\Illuminate\Support\Facades\Crypt::encryptString(json_encode($session->get('disc_chat',[]),JSON_THROW_ON_ERROR));$response->setData($payload);}
        return $response->header('Cache-Control','no-store');
    }
}
