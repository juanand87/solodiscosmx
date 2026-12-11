<?php
namespace Tests\Feature;

use App\Models\{Album, Offer, Store, AiChatSetting};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mxn_prices_and_differences_keep_centavos(): void
    {
        $first=$this->offer(1000,['price'=>1175.50]);
        $this->offer(1200,['price'=>1200.75]);
        $this->getJson('/api/v1/mobile/config')->assertOk()->assertJsonPath('currency','MXN');
        $this->getJson('/api/v1/mobile/catalog?format=cd')->assertOk()->assertJsonPath('items.0.price',1175.50);
        $this->getJson('/api/v1/mobile/albums/'.$first->album_id.'/cd')->assertOk()
            ->assertJsonPath('price',1175.50)->assertJsonPath('saving',25.25)
            ->assertJsonPath('offers.1.price',1200.75)->assertJsonPath('offers.1.difference',25.25);
    }

    private function offer(int $price = 10000, array $attributes = [], array $storeAttributes = []): Offer
    {
        $store = Store::create($storeAttributes + ['name'=>'Shop '.Store::count(), 'url'=>'https://shop'.Store::count().'.example', 'platform'=>'woocommerce', 'active'=>true]);
        $album = Album::firstOrCreate(['match_key'=>'mobile-queen'], ['artist'=>'Queen', 'title'=>'Greatest Hits']);
        return Offer::create($attributes + ['store_id'=>$store->id, 'album_id'=>$album->id, 'external_id'=>uniqid(), 'title'=>'Queen - Greatest Hits', 'format'=>'cd', 'condition'=>'new', 'price'=>$price, 'currency'=>'MXN', 'availability'=>'in_stock', 'checked_at'=>now(), 'url'=>$store->url.'/product', 'image'=>$store->url.'/cover.jpg']);
    }

    public function test_catalogue_uses_public_prices_and_filters_without_exposing_private_store_fields(): void
    {
        $own=$this->offer(16000); $this->offer(10000);
        $this->offer(100, [], ['active'=>false]);
        $this->offer(100, [], ['portal_limited'=>true,'catalog_visibility_percent'=>0]);
        $this->offer(100, ['availability'=>'out_of_stock']);
        $this->offer(100, ['checked_at'=>now()->subDays(8)]);
        $this->offer(100, ['currency'=>'USD']);
        $this->offer(20000, ['format'=>'vinyl','condition'=>'used']);
        $this->getJson('/api/v1/mobile/catalog?format=cd&q=Queen')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.price',10000)->assertJsonPath('items.0.stores',2)->assertJsonPath('has_more',false);
        $this->getJson('/api/v1/mobile/catalog?store_id='.$own->store_id)->assertOk()->assertJsonPath('items.0.price',16000)->assertJsonPath('items.0.stores',2);
        $this->getJson('/api/v1/mobile/catalog?format=cd&condition=used')->assertOk()->assertJsonCount(0,'items');
        $this->getJson('/api/v1/mobile/catalog?format=dvd')->assertUnprocessable();
        $this->getJson('/api/v1/mobile/catalog?store_id=9999')->assertNotFound();
        $stores=$this->getJson('/api/v1/mobile/stores')->assertOk()->json('items');
        $this->assertSame(['id','name','logo','cd','vinyl','url'],array_keys($stores[0]));
        $this->getJson('/api/v1/mobile/config')->assertOk()->assertJsonPath('currency','MXN')->assertJsonMissing(['api_key'=>'anything']);
    }

    public function test_catalogue_pagination_keeps_filters_and_has_no_missing_or_repeated_discs(): void
    {
        for($i=0;$i<23;$i++) {
            $album=Album::create(['artist'=>'Pagination artist','title'=>'Record '.$i,'match_key'=>'page-'.$i]);
            $this->offer(10000+$i,['album_id'=>$album->id]);
        }
        $first=$this->getJson('/api/v1/mobile/catalog?q=Pagination&format=cd&sort=price')->assertOk()->assertJsonCount(20,'items')->assertJsonPath('has_more',true)->json('items');
        $second=$this->getJson('/api/v1/mobile/catalog?q=Pagination&format=cd&sort=price&page=2')->assertOk()->assertJsonCount(3,'items')->assertJsonPath('has_more',false)->json('items');
        $this->assertCount(23,array_unique(array_column(array_merge($first,$second),'id')));
        $this->assertSame(10020,$second[0]['price']);
    }

    public function test_detail_compares_distinct_stores_includes_third_price_ties_and_rejects_unavailable_records(): void
    {
        $first=$this->offer();
        $duplicate=$first->replicate(); $duplicate->external_id='duplicate'; $duplicate->price=11000; $duplicate->save();
        $this->offer(10000); $this->offer(15000); $this->offer(15000); $this->offer(20000);
        $this->offer(100,['availability'=>'out_of_stock']);
        $response=$this->getJson('/api/v1/mobile/albums/'.$first->album_id.'/cd')->assertOk()->assertJsonPath('stores',5)->assertJsonPath('saving',10000)->assertJsonCount(5,'offers');
        $offers=$response->json('offers');
        $this->assertSame([10000,10000,15000,15000,20000],array_column($offers,'price'));
        $this->assertSame([true,true,true,true,false],array_column($offers,'recommended'));
        $this->assertSame([true,true,false,false,false],array_column($offers,'best'));
        $this->assertSame([0,0,5000,5000,10000],array_column($offers,'difference'));
        $this->assertStringContainsString('/ir/'.$first->id,$offers[0]['url']);
        $this->assertStringContainsString('utm_source=solodiscos_app',$offers[0]['url']);
        $this->getJson('/api/v1/mobile/albums/'.$first->album_id.'/vinyl')->assertNotFound();
        $this->getJson('/api/v1/mobile/albums/'.$first->album_id.'/cd?condition=used')->assertNotFound();
    }

    public function test_discount_percentage_uses_recorded_initial_price_and_respects_filters(): void
    {
        $offer=$this->offer(15000);
        DB::table('offer_observations')->insert(['offer_id'=>$offer->id,'price'=>20000,'currency'=>'MXN','availability'=>'in_stock','created_at'=>now()->subDay()]);
        $this->offer(2000);
        $this->getJson('/api/v1/mobile/discounts?format=cd')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.initial_price',20000)->assertJsonPath('items.0.percent',25)->assertJsonPath('items.0.price',15000);
        $this->getJson('/api/v1/mobile/discounts?format=vinyl')->assertOk()->assertJsonCount(0,'items');
    }

    public function test_native_cors_allows_only_our_app_origins_and_marks_api_non_indexable(): void
    {
        foreach(['https://localhost','capacitor://localhost'] as $origin){
            $this->withHeaders(['Origin'=>$origin,'Access-Control-Request-Method'=>'POST','Access-Control-Request-Headers'=>'content-type,x-solodiscos-client'])->options('/api/v1/mobile/chat')->assertSuccessful()->assertHeader('Access-Control-Allow-Origin',$origin);
        }
        $this->withHeaders(['Origin'=>'https://unrelated.example','Access-Control-Request-Method'=>'POST'])->options('/api/v1/mobile/chat')->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->getJson('/api/v1/mobile/config')->assertHeader('X-Robots-Tag','noindex, nofollow');
    }

    public function test_views_are_aggregated_and_repeat_requests_deduplicated_by_daily_token(): void
    {
        $offer=$this->offer(); $path='/api/v1/mobile/albums/'.$offer->album_id.'/cd';
        $this->getJson($path)->assertOk();
        $this->assertSame(0,DB::table('engagement_days')->count());
        $headers=['User-Agent'=>'SoloDiscos Android / Mozilla Mobile','X-SoloDiscos-Client'=>'58800b1e-94f1-4b53-a439-18403d262333'];
        $this->getJson($path,$headers)->assertOk(); $this->getJson($path,$headers)->assertOk();
        $this->assertSame(1,(int)DB::table('engagement_days')->where('kind','album_view')->sum('total'));
        $headers['X-SoloDiscos-Client']='68800b1e-94f1-4b53-a439-18403d262333'; $this->getJson($path,$headers)->assertOk();
        $this->assertSame(2,(int)DB::table('engagement_days')->where('kind','album_view')->sum('total'));
    }

    public function test_chat_keeps_context_encrypted_without_cookies_and_reuses_existing_budget(): void
    {
        Http::preventStrayRequests(); $this->offer();
        AiChatSetting::create(['id'=>1,'enabled'=>true,'api_key'=>'sk-private-test-only','monthly_budget_cents'=>1000,'daily_limit'=>100]);
        $intent=['artist'=>'Queen','album'=>'Greatest Hits','format'=>'cd','condition'=>null,'max_price'=>null,'store'=>null];
        Http::fake(['api.openai.com/*'=>Http::response(['status'=>'completed','usage'=>['input_tokens'=>100,'output_tokens'=>50],'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($intent)]]]]])]);
        $first=$this->postJson('/api/v1/mobile/chat',['message'=>'queeen greathits en cd'])->assertOk()->assertJsonCount(1,'results')->assertDontSee('sk-private-test-only');
        $token=$first->json('conversation'); $this->assertNotEmpty($token); $this->assertStringNotContainsString('Queen',$token);
        $this->postJson('/api/v1/mobile/chat',['message'=>'hasta 20000','conversation'=>$token])->assertOk();
        $this->assertSame(2,(int)DB::table('ai_chat_usage')->sum('requests'));
        $this->postJson('/api/v1/mobile/chat',['message'=>'Queen','conversation'=>'tampered'])->assertUnprocessable();
        Http::assertSentCount(2);
    }
}
