<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use App\Models\{Store,Offer,ScrapeRun};
use App\Jobs\ScrapeStore;
use App\Services\{StoreClient,CatalogImporter};
class TocadiscosTest extends TestCase {
    use RefreshDatabase;
    private function product(int $id,bool $stock=true):array {
        return ['id'=>$id,'type'=>'simple','name'=>'Artist - Album '.$id,'categories'=>[['name'=>'VINILOS','slug'=>'vinilos']],
            'permalink'=>'https://tocadiscos.cl/producto/'.$id,'prices'=>['price'=>'25900','currency_minor_unit'=>0,'currency_code'=>'CLP'],'is_in_stock'=>$stock,'is_purchasable'=>$stock];
    }
    public function test_registration_is_idempotent_and_scraping_is_not_duplicated():void {
        Queue::fake();$this->artisan('stores:add-tocadiscos',['--scrape'=>true])->assertSuccessful();
        $this->artisan('stores:add-tocadiscos',['--scrape'=>true])->assertSuccessful();
        $this->assertDatabaseCount('stores',1);$this->assertDatabaseCount('scrape_runs',1);Queue::assertPushed(ScrapeStore::class,1);
        $store=Store::first();$this->assertSame('woocommerce',$store->platform);$this->assertSame('unknown',$store->default_condition);
        $store->update(['active'=>false,'default_condition'=>'used']);$this->artisan('stores:add-tocadiscos')->assertSuccessful();
        $this->assertFalse($store->fresh()->active);$this->assertSame('used',$store->fresh()->default_condition);
    }
    public function test_ten_item_pages_continue_in_batches_without_marking_unseen_items_sold():void {
        Queue::fake();config(['scraping.woocommerce_catalogs'=>['tocadiscos.cl'=>['page_size'=>10,'send_per_page'=>false,'pages_per_batch'=>1]]]);
        $this->artisan('stores:add-tocadiscos')->assertSuccessful();$store=Store::first();$run=ScrapeRun::create(['store_id'=>$store->id]);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->once()->with('https://tocadiscos.cl','/wp-json/wc/store/v1/products',['page'=>1,'stock_status'=>['instock','outofstock','onbackorder']])->andReturn(array_map(fn($id)=>$this->product($id),range(1,10)));
        $client->shouldReceive('get')->once()->with('https://tocadiscos.cl','/wp-json/wc/store/v1/products',['page'=>2,'stock_status'=>['instock','outofstock','onbackorder']])->andReturn([$this->product(11)]);
        $this->app->instance(StoreClient::class,$client);$importer=app(CatalogImporter::class);
        (new ScrapeStore($run->id))->handle($importer);
        $this->assertSame('queued',$run->fresh()->status);$this->assertSame(10,$run->fresh()->imported);$this->assertSame(2,$store->fresh()->next_page);
        $this->assertNull($store->fresh()->last_success_at);$this->assertSame(0,\Illuminate\Support\Facades\DB::table('offer_events')->whereIn('type',['possible_sale','out_of_stock'])->count());
        Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->runId===$run->id && $job->delay instanceof \DateTimeInterface && $job->delay->lessThanOrEqualTo(now()));
        (new ScrapeStore($run->id))->handle($importer);
        $this->assertSame('success',$run->fresh()->status);$this->assertSame(11,$run->fresh()->imported);$this->assertDatabaseCount('offers',11);
        $this->assertEquals(25900,Offer::first()->price);$this->assertSame('vinyl',Offer::first()->format);$this->assertSame('unknown',Offer::first()->condition);
        $this->assertSame(1,$store->fresh()->next_page);$this->assertNotNull($store->fresh()->last_success_at);
    }
    public function test_warnings_from_earlier_batches_are_preserved():void {
        config(['scraping.woocommerce_catalogs'=>['tocadiscos.cl'=>['page_size'=>10,'send_per_page'=>false,'pages_per_batch'=>1]]]);
        $this->artisan('stores:add-tocadiscos')->assertSuccessful();$store=Store::first();$run=ScrapeRun::create(['store_id'=>$store->id]);
        $products=array_map(fn($id)=>$this->product($id),range(1,10));$products[0]['type']='variable';
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->withArgs(fn($b,$p,$q)=>$q['page']===1)->andReturn($products);
        $client->shouldReceive('get')->once()->withArgs(fn($b,$p,$q)=>$q['page']===2)->andReturn([$this->product(11)]);
        $this->app->instance(StoreClient::class,$client);app(CatalogImporter::class)->run($run);
        $this->assertSame(1,$run->fresh()->continuation_state['skipped']);$run->refresh();app(CatalogImporter::class)->run($run);
        $this->assertSame('warning',$run->fresh()->status);$this->assertStringContainsString('1 productos variables',$run->fresh()->message);
    }
    public function test_slow_pages_checkpoint_on_time_budget_and_keep_the_next_page():void {
        config(['scraping.woocommerce_catalogs'=>['tocadiscos.cl'=>['page_size'=>10,'send_per_page'=>false,'pages_per_batch'=>50,'batch_seconds'=>1]]]);
        $this->artisan('stores:add-tocadiscos')->assertSuccessful();$store=Store::first();$store->update(['next_page'=>851]);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->once()->withArgs(fn($b,$p,$q)=>$q['page']===851&&!isset($q['per_page']))->andReturnUsing(function(){usleep(1100000);return array_map(fn($id)=>$this->product($id),range(8510,8519));});
        $this->app->instance(StoreClient::class,$client);app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->fresh()->status);$this->assertSame(852,$store->fresh()->next_page);
        $this->assertSame(10,$run->fresh()->imported);$this->assertNull($store->fresh()->last_success_at);
        $this->assertSame(0,\Illuminate\Support\Facades\DB::table('offer_events')->whereIn('type',['possible_sale','out_of_stock'])->count());
    }
    public function test_small_pages_can_continue_past_page_two_hundred():void {
        $this->artisan('stores:add-tocadiscos')->assertSuccessful();$store=Store::first();$store->update(['next_page'=>201]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->withArgs(fn($b,$p,$q)=>$q['page']===201&&!isset($q['per_page']))->andReturn([$this->product(2011)]);
        $this->app->instance(StoreClient::class,$client);$run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);$this->assertSame(201,$run->fresh()->current_page);$this->assertDatabaseCount('offers',1);
    }
    public function test_a_failed_later_page_preserves_the_previous_stock_and_cursor():void {
        config(['scraping.woocommerce_catalogs'=>['tocadiscos.cl'=>['page_size'=>10,'send_per_page'=>false,'pages_per_batch'=>1]]]);$this->artisan('stores:add-tocadiscos')->assertSuccessful();
        $store=Store::first();$run=ScrapeRun::create(['store_id'=>$store->id]);$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->once()->andReturn(array_map(fn($id)=>$this->product($id),range(1,10)));
        $client->shouldReceive('get')->once()->andThrow(new \RuntimeException('HTTP 503'));
        $this->app->instance(StoreClient::class,$client);$importer=app(CatalogImporter::class);$importer->run($run);$run->refresh();$importer->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertSame(2,$store->fresh()->next_page);$this->assertSame(10,Offer::where('availability','in_stock')->whereNull('missing_since')->count());
    }
}
