<?php

use App\Services\MixupCatalog;
use App\Services\PriceHistory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $stores=DB::table('stores')->where('platform','mixup')->pluck('id');
            DB::table('offers')->whereIn('store_id',$stores)->orderBy('id')->chunkById(300,function($offers){
                foreach($offers as $offer){
                    $source=json_decode($offer->source_metadata??'{}',true)??[];
                    $imported=MixupCatalog::isImported($source);
                    // Old imports did not retain the brand. Hide unverified records
                    // until the filtered refresh confirms their origin, including manual identities.
                    if(!$imported && ($source['mixup_policy_version']??null)===MixupCatalog::POLICY_VERSION)continue;
                    $reason=$imported?MixupCatalog::IMPORTED_REASON:MixupCatalog::PENDING_ORIGIN_REASON;
                    DB::table('offers')->where('id',$offer->id)->update(['excluded_reason'=>$offer->excluded_reason?:$reason,'seo_updated_at'=>now()]);
                    DB::table('offer_price_tracking')->where('offer_id',$offer->id)->update(['status'=>'closed','closed_at'=>now(),'close_reason'=>'mixup_import_policy']);
                }
            });
        });
        PriceHistory::invalidate();
    }

    public function down(): void
    {
        // Do not republish imports or records without a verified origin on rollback.
    }
};
