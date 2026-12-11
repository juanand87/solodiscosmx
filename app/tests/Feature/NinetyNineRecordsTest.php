<?php

namespace Tests\Feature;

use App\Models\{Store,Offer,ScrapeRun};
use App\Services\{NinetyNineRecords,StoreClient,CatalogImporter};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NinetyNineRecordsTest extends TestCase
{
    use RefreshDatabase;

    private function html(string $artists='<a href="/artista/genesis-owusu/">Genesis Owusu</a>'): string
    {
        // Minimal fixture representing the separate artist and album seen on the public page.
        return '<main><div class="summary entry-summary">'.$artists.'<h1 class="product_title">Redstar Wu And The Worldwide Scourge</h1></div><section class="related"><a href="/artista/beastie-boys/">Beastie Boys</a></section></main>';
    }

    private function store(): Store
    {
        return Store::create(['name'=>'99 Records','url'=>'https://99-records.com','platform'=>'woocommerce','currency'=>'MXN','default_condition'=>'unknown','logo_checked_at'=>now(),'active'=>true]);
    }

    private function product(): array
    {
        return ['id'=>99,'type'=>'simple','name'=>'Redstar Wu And The Worldwide Scourge','permalink'=>'https://99-records.com/product/redstar-wu-and-the-worldwide-scourge/',
            'prices'=>['price'=>'117550','regular_price'=>'125000','currency_minor_unit'=>2,'currency_code'=>'MXN'],
            'categories'=>[['name'=>'Vinilo','slug'=>'vinilo']],'sku'=>'M4234014','is_in_stock'=>true,'is_purchasable'=>true];
    }

    public function test_artist_is_read_from_the_product_summary_without_using_related_artists(): void
    {
        $adapter=app(NinetyNineRecords::class);
        $this->assertSame(['Genesis Owusu'],$adapter->artistsFromHtml($this->html(),'Redstar Wu And The Worldwide Scourge'));
        $this->assertSame([],$adapter->artistsFromHtml($this->html(),'Another Album'));
        $this->assertFalse(NinetyNineRecords::handles('https://99-records.com.evil.example'));
        $this->assertTrue(NinetyNineRecords::handles('https://www.99-records.com/'));
    }

    public function test_explicit_artist_attribute_preserves_the_complete_album_title(): void
    {
        $client=\Mockery::mock(StoreClient::class);$client->shouldNotReceive('html');$this->app->instance(StoreClient::class,$client);
        $source=app(NinetyNineRecords::class)->enrich('Album - Deluxe',['attributes'=>['Artista: Genesis Owusu'],'categories'=>['Vinilo']],'','https://99-records.com/product/album/');
        $this->assertSame('Genesis Owusu',$source['artist']);$this->assertSame('Album - Deluxe',$source['album']);$this->assertFalse($source['identity_pending']);
        $book=app(NinetyNineRecords::class)->enrich('El año de los apéndices inflamados',['categories'=>['Libros']],'','https://99-records.com/product/book/');
        $this->assertArrayNotHasKey('artist',$book);
    }

    public function test_woocommerce_imports_artist_album_current_mxn_price_and_real_stock(): void
    {
        $store=$this->store();$product=$this->product();$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->twice()->with($store->url,'/wp-json/wc/store/v1/products',['per_page'=>20,'page'=>1,'stock_status'=>['instock','outofstock','onbackorder']])->andReturn([$product],[array_replace($product,['is_in_stock'=>false])]);
        $client->shouldReceive('html')->twice()->with($store->url,'/product/redstar-wu-and-the-worldwide-scourge/')->andReturn($this->html());
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);$offer=$store->offers()->sole();
        $this->assertSame('Genesis Owusu',$offer->album->artist);$this->assertSame($product['name'],$offer->album->title);
        $this->assertEquals(1175.50,$offer->price);$this->assertSame('MXN',$offer->currency);$this->assertSame('vinyl',$offer->format);$this->assertTrue($offer->isPublished());
        $this->assertNull($offer->source_metadata['barcode']);$this->assertSame('M4234014',$offer->source_metadata['sku']);
        app(CatalogImporter::class)->run(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('out_of_stock',$offer->fresh()->availability);$this->assertFalse($offer->fresh()->isPublished());
    }

    public function test_unverified_artist_stays_unpublished_with_a_visible_warning(): void
    {
        $store=$this->store();$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->once()->andReturn([$this->product()]);
        $client->shouldReceive('html')->once()->andReturn($this->html('<a href="/artista/first/">First</a><a href="/artista/second/">Second</a>'));
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('warning',$run->fresh()->status);$this->assertStringContainsString('sin artista verificable',$run->fresh()->message);
        $this->assertNull($store->offers()->sole()->album_id);$this->assertFalse($store->offers()->sole()->isPublished());
    }

    public function test_a_blocked_request_stops_without_hiding_existing_products_or_trying_another_endpoint(): void
    {
        $store=$this->store();$offer=Offer::create(['store_id'=>$store->id,'external_id'=>'old','title'=>'Existing','format'=>'vinyl','condition'=>'new','price'=>800,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now()->subDay(),'url'=>$store->url.'/product/old/']);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andThrow(new \RuntimeException('HTTP 403 Forbidden'));$client->shouldNotReceive('html');$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertStringContainsString('habilitar el acceso',$run->fresh()->message);
        $this->assertNull($offer->fresh()->missing_since);$this->assertSame('in_stock',$offer->fresh()->availability);$this->assertNull($store->fresh()->last_success_at);
    }

    public function test_an_unexpected_source_currency_is_not_relabelled_as_mxn(): void
    {
        $store=$this->store();$product=$this->product();$product['prices']['currency_code']='USD';
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn([$product]);$client->shouldNotReceive('html');$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertStringContainsString('moneda distinta de MXN',$run->fresh()->message);$this->assertDatabaseCount('offers',0);
    }

    public function test_a_manual_identity_is_preserved_and_does_not_need_an_extra_artist_request(): void
    {
        $store=$this->store();$album=\App\Models\Album::create(['artist'=>'Verified artist','title'=>'Verified album','match_key'=>'99-manual']);
        $offer=Offer::create(['store_id'=>$store->id,'external_id'=>'99','album_id'=>$album->id,'reviewed'=>true,'title'=>'Existing','format'=>'vinyl','condition'=>'new','price'=>800,'currency'=>'MXN','availability'=>'in_stock','url'=>$this->product()['permalink']]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn([$this->product()]);$client->shouldNotReceive('html');$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);$this->assertSame($album->id,$offer->fresh()->album_id);$this->assertTrue($offer->fresh()->reviewed);$this->assertEquals(1175.50,$offer->fresh()->price);
    }
}
