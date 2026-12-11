<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        $column=collect(Schema::getColumns('stores'))->firstWhere('name','currency');
        if(trim((string)($column['default']??''),"'\"")!=='MXN')
            Schema::table('stores', fn (Blueprint $table) => $table->string('currency',3)->default('MXN')->change());
        // These Mexican Shopify stores were entered when the form only offered CLP.
        // Their source prices are MXN: correct the label, never the numeric amount.
        $verified=['vinilo33.mx','ballenarecords.com','topicashop.com'];
        DB::transaction(function () use ($verified) {
            foreach(DB::table('stores')->where('platform','shopify')->whereIn('currency',['CLP','MXN'])->get(['id','url']) as $store) {
                $host=preg_replace('/^www\./i','',strtolower(parse_url($store->url,PHP_URL_HOST)??''));
                if(!in_array($host,$verified,true))continue;
                $offers=DB::table('offers')->where('store_id',$store->id)->whereIn('currency',['CLP','MXN'])
                    ->where(function($query){
                        $query->where('currency','CLP');
                        foreach(['offer_observations','offer_events'] as $table)
                            $query->orWhereExists(fn($sub)=>$sub->selectRaw('1')->from($table)->whereColumn($table.'.offer_id','offers.id')->where($table.'.currency','CLP'));
                    })->pluck('id');
                foreach($offers->chunk(500) as $ids) {
                    DB::table('offers')->whereIn('id',$ids)->update(['currency'=>'MXN','seo_updated_at'=>now()]);
                    foreach(['offer_observations','offer_events'] as $table) {
                        DB::table($table)->whereIn('offer_id',$ids)->where('currency','CLP')->update(['currency'=>'MXN']);
                    }
                    DB::table('offer_price_tracking')->whereIn('offer_id',$ids)->update(['status'=>'closed','closed_at'=>now(),'close_reason'=>'currency_metadata_corrected']);
                }
                DB::table('stores')->where('id',$store->id)->update(['currency'=>'MXN']);
            }
        });
    }
    public function down(): void {
        // Corrected source-currency labels must not be turned back into false CLP prices.
        Schema::table('stores', fn (Blueprint $table) => $table->string('currency',3)->default('CLP')->change());
    }
};
