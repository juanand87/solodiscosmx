<?php
namespace App\Services;
use App\Models\{AvailabilityAlert,Offer};
use Illuminate\Support\Facades\DB;
class BackInStockReport {
    public function query(string $tab='waiting') {
        $pending=AvailabilityAlert::whereNotNull('confirmed_at')->whereNull('notified_at')->whereNull('cancelled_at')
            ->select('album_id','format')->selectRaw('COUNT(*) as waiting')->groupBy('album_id','format');
        $requests=AvailabilityAlert::whereNull('cancelled_at')->select('album_id','format')->selectRaw('COUNT(*) as registered')->groupBy('album_id','format');
        $returns=DB::table('offer_events as e')->join('offers as returned','returned.id','=','e.offer_id')
            ->where('e.type','restocked')->where('e.previous_availability','out_of_stock')->where('e.availability','in_stock')
            ->select('returned.album_id','returned.format')->selectRaw('MAX(e.occurred_at) as returned_at')->groupBy('returned.album_id','returned.format');
        return DB::query()->fromSub(Offer::available()->select('offers.*')->toBase(),'o')
            ->join('albums as a','a.id','=','o.album_id')
            ->leftJoinSub($pending,'pending',fn($j)=>$j->on('pending.album_id','=','o.album_id')->on('pending.format','=','o.format'))
            ->leftJoinSub($requests,'requests',fn($j)=>$j->on('requests.album_id','=','o.album_id')->on('requests.format','=','o.format'))
            ->leftJoinSub($returns,'returns',fn($j)=>$j->on('returns.album_id','=','o.album_id')->on('returns.format','=','o.format'))
            ->where(fn($q)=>$q->whereNotNull('returns.returned_at')->orWhereNotNull('requests.registered'))
            ->when($tab==='waiting',fn($q)=>$q->where('pending.waiting','>',0))
            ->select('o.album_id','o.format','a.artist','a.title','a.slug','pending.waiting','requests.registered','returns.returned_at')
            ->selectRaw('COUNT(DISTINCT o.store_id) as stores, MIN(CASE WHEN o.currency = ? THEN o.price END) as price',['MXN'])
            ->groupBy('o.album_id','o.format','a.artist','a.title','a.slug','pending.waiting','requests.registered','returns.returned_at');
    }
}
