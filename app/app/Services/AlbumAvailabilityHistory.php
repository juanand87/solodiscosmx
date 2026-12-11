<?php
namespace App\Services;
use App\Models\Album;
use Illuminate\Support\Facades\DB;
class AlbumAvailabilityHistory {
    public function rows(Album $album,string $format): array {
        $offers=$album->offers()->discoverable()->where('format',$format)->with('store')->get();
        $ids=$offers->pluck('id');$candidates=[];
        $add=function($offer,$price,$currency,$at)use(&$candidates){
            if(!$at || !$price || $price<=0 || !in_array($currency,['MXN','USD','EUR']))return;
            $candidates[]=['store'=>$offer->store,'price'=>$price,'currency'=>$currency,'at'=>\Carbon\Carbon::parse($at)];
        };
        $observations=DB::table('offer_observations')->whereIn('offer_id',$ids)->where('availability','in_stock')->orderByDesc('created_at')->get()->groupBy('offer_id');
        $events=DB::table('offer_events')->whereIn('offer_id',$ids)->where('type','out_of_stock')->where('previous_availability','in_stock')->whereNotNull('previous_checked_at')->orderByDesc('occurred_at')->get()->groupBy('offer_id');
        foreach($offers as $offer){
            if($offer->availability==='in_stock' && !$offer->missing_since)$add($offer,$offer->price,$offer->currency,$offer->checked_at);
            if($row=$observations->get($offer->id)?->first())$add($offer,$row->price,$row->currency,$row->created_at);
            if($row=$events->get($offer->id)?->first())$add($offer,$row->previous_price,$row->currency,$row->previous_checked_at);
        }
        return collect($candidates)->sortByDesc('at')->unique(fn($row)=>$row['store']->id)->values()->all();
    }
}
