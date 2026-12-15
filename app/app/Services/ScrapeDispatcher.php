<?php
namespace App\Services;
use App\Models\{Store,ScrapeRun};
use App\Jobs\ScrapeStore;
use Illuminate\Support\Facades\DB;
class ScrapeDispatcher {
    public function dispatch(Store $store): bool {
        return DB::transaction(function() use($store) {
            $store=Store::whereKey($store->id)->lockForUpdate()->firstOrFail();
            if (!$store->active || $store->runs()->whereIn('status',['queued','running'])->exists()) return false;
            $musiclab=$store->platform==='shopify' && MusiclabCatalog::handles($store->url);
            $emma=$store->platform==='shopify' && EmmaCatalog::handles($store->url);
            $selecto=$store->platform==='shopify' && SelectoBeatsCatalog::handles($store->url);
            $salvaje=$store->platform==='shopify' && SalvajeCatalog::handles($store->url);
            $previous=$store->platform==='mixup'||$musiclab||$emma||$selecto||$salvaje?$store->runs()->latest('id')->first():null;
            $resumeMixup=$previous && $store->platform==='mixup' && !empty($previous->continuation_state['mixup_cursor']) && MixupCatalog::isTransientError($previous->message??'');
            $resumeMusiclab=$previous && (($musiclab||$emma||$selecto||$salvaje) && preg_match('/\bHTTP 429\b/',$previous->message??'')
                || $musiclab && preg_match('/\bHTTP(?: request returned status code)?\s*:?[ ]*401\b/',$previous->message??''));
            if($previous && $previous->status==='failed' && $previous->started_at && ($resumeMixup||$resumeMusiclab)){
                $state=$previous->continuation_state;
                unset($state['mixup_retries']);
                unset($state['musiclab_retries'],$state['musiclab_retry_after']);
                $previous->update(['status'=>'queued','finished_at'=>null,'heartbeat_at'=>now(),'continuation_state'=>$state,
                    'message'=>($salvaje?'Salvaje':($selecto?'Selecto Beats':($emma?'Emma':($musiclab?'Musiclab':'Mixup')))).': retomando el lote guardado después de un error temporal.']);
                $run=$previous;
            }else{
                $run=ScrapeRun::create(['store_id'=>$store->id]);
            }
            ScrapeStore::dispatch($run->id)->afterCommit(); return true;
        });
    }
}
