<?php

namespace Tests\Feature;

use App\Models\{Store, ScrapeRun, Offer};
use App\Services\{StoreClient, CatalogImporter};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BallenaPaginationTest extends TestCase
{
    use RefreshDatabase;

    private function store(): Store
    {
        return Store::create(['name'=>'Ballena Records', 'url'=>'https://ballenarecords.com', 'platform'=>'shopify', 'currency'=>'MXN', 'default_format'=>'vinyl', 'default_condition'=>'new', 'active'=>true, 'logo_checked_at'=>now()]);
    }

    private function product(int $id, bool $available = true): array
    {
        return ['id'=>$id, 'title'=>'Artist - Album '.$id, 'handle'=>'album-'.$id,
            'variants'=>[['id'=>$id * 10, 'title'=>'Default Title', 'price'=>'800', 'available'=>$available]]];
    }

    public function test_short_nonempty_pages_are_followed_until_an_empty_page(): void
    {
        $store=$this->store();
        $client=\Mockery::mock(StoreClient::class);
        $pages=[1=>[$this->product(1)],2=>[$this->product(2),$this->product(3,false)],3=>[$this->product(4)],4=>[]];
        foreach($pages as $page=>$products){
            $client->shouldReceive('get')->once()->with($store->url,'/products.json',['limit'=>100,'page'=>$page])->andReturn(['products'=>$products]);
        }
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);
        $this->assertSame(4,$run->fresh()->current_page);
        $this->assertSame(3,$run->fresh()->imported);
        $this->assertSame(['10','20','40'],$store->offers()->orderBy('external_id')->pluck('external_id')->all());
        $this->assertStringContainsString('Se omitieron 1 productos sin stock',$run->fresh()->message);
        $this->assertSame(1,$store->fresh()->next_page);
    }

    public function test_short_collection_pages_also_continue_until_empty(): void
    {
        config(['scraping.shopify_collections'=>['ballenarecords.com'=>['all']]]);
        $store=$this->store();
        $client=\Mockery::mock(StoreClient::class);
        foreach([1=>[$this->product(1)],2=>[$this->product(2)],3=>[]] as $page=>$products){
            $client->shouldReceive('get')->once()->with($store->url,'/collections/all/products.json',['limit'=>100,'page'=>$page])->andReturn(['products'=>$products]);
        }
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);
        $this->assertSame(2,$store->offers()->count());
    }

    public function test_repeated_pages_fail_without_unpublishing_unseen_existing_offers(): void
    {
        $store=$this->store();
        $existing=Offer::create(['store_id'=>$store->id,'external_id'=>'999','title'=>'Artist - Existing','format'=>'vinyl','condition'=>'new','price'=>800,'currency'=>'MXN','availability'=>'in_stock','url'=>$store->url.'/products/existing','checked_at'=>now()->subDay()]);
        $client=\Mockery::mock(StoreClient::class);
        foreach([1,2] as $page){
            $client->shouldReceive('get')->once()->with($store->url,'/products.json',['limit'=>100,'page'=>$page])->andReturn(['products'=>[$this->product(1)]]);
        }
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);
        $this->assertStringContainsString('repitió productos',$run->fresh()->message);
        $this->assertNull($existing->fresh()->missing_since);
        $this->assertSame('in_stock',$existing->fresh()->availability);
        $this->assertNull($store->fresh()->last_success_at);
    }
}
