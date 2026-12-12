<?php
namespace App\Services;
use App\Models\{Store,StoreAccount,StoreVisibilityNotice,Offer};
use App\Jobs\SendStoreVisibilityNotice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
class StoreVisibilityNotices {
    public function recipient(Store $store):?string {
        if($store->contact_email)return $store->contact_email;
        foreach(StoreAccount::where('store_id',$store->id)->whereNotNull('email_verified_at')->orderBy('id')->get() as $account)
            if(app(StoreDomain::class)->matches($store,$account->email))return $account->email;
        return null;
    }
    public function snapshot(Store $store):array {
        $end=now(config('app.timezone'));$from=$end->copy()->startOfDay()->subDays(59);
        $started=DB::table('engagement_state')->where('id',1)->value('started_at');
        $measured=$started?Carbon::parse($started,config('app.timezone'))->timezone(config('app.timezone')):null;
        $actualFrom=$measured?$from->copy()->max($measured->copy()->startOfDay()):$from;
        $metrics=DB::table('engagement_days')->where('engagement_days.store_id',$store->id)->whereIn('engagement_days.format',['cd','vinyl'])->whereBetween('engagement_days.day',[$actualFrom->toDateString(),$end->toDateString()]);
        $counts=(clone $metrics)->select('kind')->selectRaw('SUM(total) as total')->groupBy('kind')->pluck('total','kind');
        $top=(clone $metrics)->where('kind','click')->join('offers as o','o.id','=','engagement_days.offer_id')
            ->where('o.store_id',$store->id)->select('o.id','o.title')->selectRaw('SUM(total) as clicks')->groupBy('o.id','o.title')->orderByDesc('clicks')->orderBy('o.id')->first();
        return ['version'=>1,'store_name'=>$store->name,'from'=>$from->toDateString(),'to'=>$end->toDateString(),
            'measured_from'=>$measured&&$measured->lte($end)?$actualFrom->toDateString():null,
            'views'=>(int)($counts['product_view']??0),'clicks'=>(int)($counts['click']??0),
            'top_title'=>$top&&(int)$top->clicks>0?$top->title:null,'top_clicks'=>(int)($top->clicks??0),
            'eligible_products'=>Offer::eligibleForPublication()->where('store_id',$store->id)->count(),
            'visible_products'=>Offer::available()->where('store_id',$store->id)->count(),
            'program_url'=>SeoMetadata::url('/tiendas/plan')];
    }
    public function changed(Store $store,int $previousPercent):?StoreVisibilityNotice {
        if(!$store->active||!$store->isLimited()||$store->visibilityPercent()>=$previousPercent)return null;
        $notice=StoreVisibilityNotice::create(['store_id'=>$store->id,'recipient'=>$this->recipient($store),
            'visibility_percent'=>$store->visibilityPercent(),'snapshot'=>$this->snapshot($store)]);
        if($notice->recipient)SendStoreVisibilityNotice::dispatch($notice->id)->afterCommit();
        return $notice;
    }
    public function retry(StoreVisibilityNotice $notice):bool {
        return DB::transaction(function()use($notice){
            $notice=StoreVisibilityNotice::whereKey($notice->id)->lockForUpdate()->firstOrFail();
            if(!in_array($notice->status,['pending','failed']))return false;
            $notice->update(['recipient'=>$this->recipient($notice->store),'status'=>'pending','last_error'=>null]);
            if(!$notice->recipient)return false;
            SendStoreVisibilityNotice::dispatch($notice->id)->afterCommit();return true;
        });
    }
}
