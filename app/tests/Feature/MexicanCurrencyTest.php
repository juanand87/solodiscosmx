<?php

namespace Tests\Feature;

use App\Models\{Album,Offer,Store};
use App\Services\ProductSeo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MexicanCurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_currency_is_mxn_and_schema_preserves_centavos(): void
    {
        $store=Store::create(['name'=>'MX','url'=>'https://example.com','platform'=>'shopify','active'=>true]);
        $this->assertSame('MXN',$store->fresh()->currency);
        $album=Album::create(['artist'=>'Artist','title'=>'Album','match_key'=>'mxn-centavos']);
        $offer=Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>'1','title'=>'Artist - Album CD','format'=>'cd','condition'=>'new','price'=>1175.50,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/product','image'=>$store->url.'/cover.jpg']);
        $album->setRelation('offers',collect([$offer->load('store')]));
        $schema=app(ProductSeo::class)->build($album,'cd','https://solodiscos.com.mx/album/test','');
        $this->assertSame('MXN',$schema['offers']['priceCurrency']);$this->assertSame(1175.50,$schema['offers']['price']);
        $this->get('/')->assertOk()->assertSee('1,175.50');
    }

    public function test_currency_correction_only_relabels_verified_mexican_shopify_prices_without_converting_amounts(): void
    {
        foreach(['https://ballenarecords.com','https://vinilo33.mx','https://topicashop.com','https://example.cl'] as $url){
            $store=Store::create(['name'=>$url,'url'=>$url,'platform'=>'shopify','currency'=>'CLP']);
            $offer=Offer::create(['store_id'=>$store->id,'external_id'=>'1','title'=>'Album','format'=>'vinyl','condition'=>'new','price'=>799.50,'currency'=>'CLP','availability'=>'in_stock','url'=>$url.'/product']);
            DB::table('offer_observations')->insert(['offer_id'=>$offer->id,'price'=>799.50,'currency'=>'CLP','availability'=>'in_stock','created_at'=>now()]);
        }
        $ballena=Store::where('url','https://ballenarecords.com')->sole();
        $ballena->update(['currency'=>'MXN']);$ballena->offers()->update(['currency'=>'MXN']);
        $usd=Offer::create(['store_id'=>$ballena->id,'external_id'=>'usd','title'=>'USD publication','format'=>'vinyl','condition'=>'new','price'=>59.99,'currency'=>'USD','availability'=>'in_stock','url'=>$ballena->url.'/usd']);
        $migration=require database_path('migrations/2026_12_10_200000_use_mexican_market_currency.php');$migration->up();
        foreach(Store::all() as $store){
            $expected=$store->url==='https://example.cl'?'CLP':'MXN';$offer=$store->offers()->where('external_id','1')->sole();
            $this->assertSame($expected,$store->currency);$this->assertSame($expected,$offer->currency);$this->assertEquals(799.50,$offer->price);
            $this->assertDatabaseHas('offer_observations',['offer_id'=>$offer->id,'currency'=>$expected,'price'=>799.50]);
        }
        $this->assertDatabaseCount('offer_events',0);
        $this->assertSame('USD',$usd->fresh()->currency);$this->assertEquals(59.99,$usd->fresh()->price);
    }
}
