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
            $previous=$store->platform==='mixup'?$store->runs()->latest('id')->first():null;
            if($previous && $previous->status==='failed' && $previous->started_at && !empty($previous->continuation_state['mixup_cursor']) && MixupCatalog::isTransientError($previous->message??'')){
                $state=$previous->continuation_state;
                unset($state['mixup_retries']);
                $previous->update(['status'=>'queued','finished_at'=>null,'heartbeat_at'=>now(),'continuation_state'=>$state,
                    'message'=>'Mixup: retomando el lote guardado después de un error temporal.']);
                $run=$previous;
            }else{
                $run=ScrapeRun::create(['store_id'=>$store->id]);
            }
            ScrapeStore::dispatch($run->id)->afterCommit(); return true;
        });
    }
}
