<?php
namespace Tests\Feature;

use App\Jobs\ScrapeStore;
use App\Models\{Album,Offer,ScrapeRun,Store};
use App\Services\{CatalogImporter,MusiclabCatalog,ProductNormalizer,ScrapeDispatcher,StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\{RequestException,Response};
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MusiclabCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function store(): Store
    {
        return Store::create(['name'=>'Musiclab','platform'=>'shopify','url'=>'https://www.musiclab.mx','currency'=>'MXN','logo_checked_at'=>now(),'default_format'=>'vinyl']);
    }

    private function product(int $id,string $title,string $type='',bool $available=true): array
    {
        return ['id'=>$id,'title'=>$title,'product_type'=>$type,'vendor'=>'Musiclab','handle'=>'disco-'.$id,'variants'=>[['id'=>$id+1000,'title'=>'Default Title','price'=>'890.50','available'=>$available]]];
    }

    private function finish(ScrapeRun $run): ScrapeRun
    {
        for($i=0;$i<8;$i++){
            app(CatalogImporter::class)->run($run->fresh());$run=$run->fresh();
            if($run->status!=='queued')return $run;
        }
        $this->fail('La extracción no terminó.');
    }

    public function test_identity_preserves_album_subtitles_cleans_edition_notes_and_does_not_correct_artist_spellings(): void
    {
        $resolver=app(MusiclabCatalog::class);
        foreach([
            ['Erykah Badu & The Alchemist : Before The World Blows (CD)','Erykah Badu & The Alchemist','Before The World Blows'],
            ['Artist : Album: Part Two - Live (Blue Vinyl)','Artist','Album: Part Two - Live'],
            ['Artist - Album : Part Two','Artist','Album : Part Two'],
            ['Seru Giran - Bicicleta (Verde Jungla Colour Vinyl)','Seru Giran','Bicicleta'],
            ['Circa Surive - On Letting Go (CD)','Circa Surive','On Letting Go'],
            ['The Lumineers - Cleopatra (10th Anniversary Edition)','The Lumineers','Cleopatra'],
            ['Artist - Album - Part Two (Deluxe Color Vinyl)','Artist','Album - Part Two'],
            ['Artist - Album (Live in London)','Artist','Album (Live in London)'],
            ['Artist &amp; Band &#8211; Album (Blue Vinyl)','Artist & Band','Album'],
        ] as [$title,$artist,$album]){
            $source=$resolver->enrich($title,['product_title'=>$title]);
            $parsed=app(ProductNormalizer::class)->parse($title,'','unknown',$source);
            $this->assertSame($artist,$parsed['artist']);$this->assertSame($album,$parsed['album']);
        }
        $source=$resolver->enrich('Album only',['product_title'=>'Album only']);
        $this->assertTrue($source['identity_pending']);$this->assertArrayNotHasKey('artist',$source);
        $this->assertFalse(MusiclabCatalog::handles('https://musiclab.mx.other.example'));
    }

    public function test_collection_membership_excludes_hidden_cassettes_and_sleeves_even_with_vinyl_fallback(): void
    {
        $store=$this->store();
        $cassette=$this->product(1,'Black Sabbath - On Air 1970');
        $sleeves=$this->product(2,"12'' Outer Sleeves - Mobile Fidelity Archival Record Sleeves");
        $cd=$this->product(3,'Circa Surive - On Letting Go (CD)');
        $vinyl=$this->product(4,'Seru Giran - Bicicleta (Verde Jungla Colour Vinyl)');
        $turntable=$this->product(5,'Brand - Model');
        $manual=Album::create(['match_key'=>str_repeat('a',64),'artist'=>'Manual','title'=>'Protected']);
        $offer=Offer::create(['store_id'=>$store->id,'external_id'=>'1001','album_id'=>$manual->id,'title'=>$cassette['title'],'reviewed'=>true,'format'=>'vinyl','condition'=>'new','price'=>600,'currency'=>'MXN','availability'=>'in_stock','url'=>$store->url.'/products/disco-1']);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($b,$path,$q,$retry)use($cassette,$sleeves,$cd,$vinyl,$turntable){
            $this->assertFalse($retry);
            return ['products'=>match($path){'/collections/cassettes/products.json'=>[$cassette],'/collections/accesorios/products.json'=>[$sleeves],'/collections/tornamesas-y-accesorios/products.json'=>[$turntable],default=>$q['page']===1?[$cassette,$sleeves,$cd,$vinyl,$turntable]:[]}];
        });$this->app->instance(StoreClient::class,$client);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertNotNull($offer->fresh()->excluded_reason);$this->assertFalse($offer->fresh()->isPublished());
        $this->assertSame($manual->id,$offer->fresh()->album_id);$this->assertTrue($offer->fresh()->reviewed);
        $this->assertNotNull($store->offers()->where('external_id','1002')->firstOrFail()->excluded_reason);
        $this->assertNotNull($store->offers()->where('external_id','1005')->firstOrFail()->excluded_reason);
        $cdOffer=$store->offers()->where('external_id','1003')->firstOrFail();$vinylOffer=$store->offers()->where('external_id','1004')->firstOrFail();
        $this->assertSame('cd',$cdOffer->format);$this->assertSame('vinyl',$vinylOffer->format);
        $this->assertSame('On Letting Go',$cdOffer->album->title);$this->assertSame('Bicicleta',$vinylOffer->album->title);
        $this->assertSame('MXN',$cdOffer->currency);$this->assertEquals(890.50,$cdOffer->price);
    }

    public function test_preparation_and_full_pages_checkpoint_before_requesting_the_next_page(): void
    {
        Queue::fake();$this->freezeTime();$store=$this->store();
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->withArgs(fn($b,$p,$q,$r)=>$p==='/products.json' && $q['page']===1)->once()->andReturn(['products'=>array_map(fn($id)=>$this->product($id,'Artist - Album '.$id.' (CD)'),range(1,100))]);
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS)]]);
        (new ScrapeStore($run->id))->handle(app(CatalogImporter::class));
        $this->assertSame('queued',$run->fresh()->status);$this->assertSame(100,$run->fresh()->imported);
        $this->assertEquals(2,$store->fresh()->next_page);
        $this->assertCount(100,$run->fresh()->continuation_state['musiclab_product_ids']);
        Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->delay->equalTo(now()->addSeconds(5)));
    }

    public function test_short_pages_continue_until_empty_with_later_products_imported(): void
    {
        $store=$this->store();
        $client=\Mockery::mock(StoreClient::class);
        foreach([1=>[$this->product(1,'Artist : First (CD)')],2=>[$this->product(2,'Artist - Second (Vinyl)')],3=>[]] as $page=>$products){
            $client->shouldReceive('get')->withArgs(fn($b,$p,$q,$r)=>$p==='/products.json' && $q['page']===$page && $q['limit']===100 && $r===false)->once()->andReturn(['products'=>$products]);
        }
        $this->app->instance(StoreClient::class,$client);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS)]]));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertSame(3,$run->current_page);$this->assertSame(2,$run->imported);
        $this->assertSame(['First','Second'],$store->offers()->with('album')->orderBy('external_id')->get()->map(fn($offer)=>$offer->album->title)->all());
    }

    public function test_429_preserves_preparation_progress_and_respects_retry_after_before_resuming(): void
    {
        Queue::fake();$this->freezeTime();$store=$this->store();
        $state=['musiclab_phase'=>1,'musiclab_excluded_ids'=>['1'=>'cassettes']];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>123,'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->withArgs(fn($b,$p,$q,$r)=>$p==='/collections/accesorios/products.json' && $r===false)->once()->andThrow(new RequestException(new Response(new \GuzzleHttp\Psr7\Response(429,['Retry-After'=>'120']))));
        $this->app->instance(StoreClient::class,$client);
        (new ScrapeStore($run->id))->handle(app(CatalogImporter::class));
        $fresh=$run->fresh();$this->assertSame('queued',$fresh->status);$this->assertSame(123,$fresh->imported);
        $this->assertSame($state['musiclab_excluded_ids'],$fresh->continuation_state['musiclab_excluded_ids']);
        $this->assertSame(1,$fresh->continuation_state['musiclab_phase']);
        Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->delay->equalTo(now()->addSeconds(120)));
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn(['products'=>[]]);$this->app->instance(StoreClient::class,$client);
        app(CatalogImporter::class)->run($fresh);
        $this->assertSame(2,$run->fresh()->continuation_state['musiclab_phase']);
        $this->assertArrayNotHasKey('musiclab_retries',$run->fresh()->continuation_state);
    }

    public function test_repeated_429_stops_after_three_retries_and_extract_resumes_the_same_run(): void
    {
        Queue::fake();$store=$this->store();$store->update(['next_page'=>3]);
        $state=['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS),'musiclab_product_ids'=>['1'=>true]];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>200,'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->times(4)->andThrow(new \RuntimeException('La tienda respondió HTTP 429. Puedes reintentar después.'));$this->app->instance(StoreClient::class,$client);
        foreach(['queued','queued','queued','failed'] as $status){
            app(CatalogImporter::class)->run($run->fresh());
            $this->assertSame($status,$run->fresh()->status);$this->assertSame(200,$run->fresh()->imported);
            $this->assertEquals(3,$store->fresh()->next_page);$this->assertSame($state['musiclab_product_ids'],$run->fresh()->continuation_state['musiclab_product_ids']);
        }
        $this->assertTrue(app(ScrapeDispatcher::class)->dispatch($store));
        $this->assertDatabaseCount('scrape_runs',1);$this->assertSame('queued',$run->fresh()->status);
        $this->assertArrayNotHasKey('musiclab_retries',$run->fresh()->continuation_state);
    }

    public function test_repeated_pages_fail_without_marking_old_offers_missing(): void
    {
        $store=$this->store();$store->update(['next_page'=>2]);
        $offer=Offer::create(['store_id'=>$store->id,'external_id'=>'1001','title'=>'Artist - Album','format'=>'cd','currency'=>'MXN','availability'=>'in_stock','url'=>$store->url.'/products/disco-1','checked_at'=>now()->subDays(2)]);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS),'musiclab_product_ids'=>['1'=>true]]]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn(['products'=>[$this->product(1,'Artist - Album (CD)')]]);$this->app->instance(StoreClient::class,$client);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertNull($offer->fresh()->missing_since);
    }

    public function test_exclusion_metadata_wins_over_format_hints_but_other_domains_keep_generic_rules(): void
    {
        $resolver=app(MusiclabCatalog::class);
        foreach([['product_type'=>'Cassette','variant_title'=>'LP'],['tags'=>['Accessories'],'product_type'=>'Vinyl'],['musiclab_exclusion_collection'=>'cassettes','product_type'=>'CD']] as $source){
            $source=$resolver->enrich('Artist - Album',$source);
            $parsed=app(ProductNormalizer::class)->parse('Artist - Album','','unknown',$source,'','vinyl');
            $this->assertNotNull($parsed['excluded_reason']);$this->assertSame('unknown',$parsed['format']);
        }
        $this->assertFalse(MusiclabCatalog::handles('https://other.example'));
    }

    public function test_http_date_retry_after_and_403_are_not_treated_as_the_same_error(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->once()->andThrow(new RequestException(new Response(new \GuzzleHttp\Psr7\Response(429,['Retry-After'=>gmdate('D, d M Y H:i:s \G\M\T',time()+300)]))));
        try{(new MusiclabCatalog($client))->page('https://www.musiclab.mx',1,['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS)]);$this->fail('Debió detectar HTTP 429.');}
        catch(\App\Services\MusiclabRateLimit $e){$this->assertGreaterThanOrEqual(295,$e->retryAfter);}
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->once()->andThrow(new RequestException(new Response(new \GuzzleHttp\Psr7\Response(403))));
        $this->expectException(RequestException::class);
        (new MusiclabCatalog($client))->page('https://www.musiclab.mx',1,['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS)]);
    }

    public function test_variants_share_album_and_a_nonexcluded_manual_identity_is_preserved(): void
    {
        $store=$this->store();$album=Album::create(['artist'=>'Manual','title'=>'Verified','match_key'=>str_repeat('b',64)]);
        $manual=Offer::create(['store_id'=>$store->id,'external_id'=>'1003','album_id'=>$album->id,'title'=>'Previous','reviewed'=>true,'format'=>'cd','condition'=>'new','currency'=>'MXN','url'=>$store->url.'/products/disco-3']);
        $product=$this->product(1,'Artist - Album (Blue Vinyl)','Vinyl');
        $product['variants'][]=['id'=>1002,'title'=>'Red Vinyl','price'=>'950','available'=>true];
        $product['variants'][]=['id'=>1003,'title'=>'Default Title','price'=>'1000','available'=>false];
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->withArgs(fn($b,$p,$q,$r)=>$q['page']===1)->once()->andReturn(['products'=>[$product]]);$client->shouldReceive('get')->withArgs(fn($b,$p,$q,$r)=>$q['page']===2)->once()->andReturn(['products'=>[]]);$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS)]]);
        $run=$this->finish($run);
        $this->assertSame('success',$run->fresh()->status,$run->fresh()->message);
        $auto=$store->offers()->where('external_id','1001')->firstOrFail();$other=$store->offers()->where('external_id','1002')->firstOrFail();
        $this->assertSame($auto->album_id,$other->album_id);$this->assertSame('Album',$auto->album->title);
        $this->assertSame($album->id,$manual->fresh()->album_id);$this->assertSame('out_of_stock',$manual->fresh()->availability);
        $this->assertFalse($manual->fresh()->isPublished());
    }

    public function test_401_retains_progress_and_manual_extract_resumes_legacy_and_current_errors(): void
    {
        Queue::fake();$store=$this->store();$store->update(['next_page'=>55]);
        $state=['musiclab_phase'=>count(MusiclabCatalog::EXCLUDED_COLLECTIONS),'musiclab_product_ids'=>['1'=>true]];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>2059,'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->withArgs(fn($b,$p,$q,$r)=>$p==='/products.json' && $q['page']===55)->once()->andThrow(new RequestException(new Response(new \GuzzleHttp\Psr7\Response(401))));
        $this->app->instance(StoreClient::class,$client);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);
        $this->assertStringContainsString('HTTP 401',$run->fresh()->message);
        Queue::assertNothingPushed();
        foreach([$run->fresh()->message,'HTTP request returned status code 401','La tienda respondió HTTP 401. Puedes reintentar después; se conservó el progreso.'] as $message){
            $run->refresh();
            $run->update(['status'=>'failed','message'=>$message,'finished_at'=>now()]);
            $this->assertTrue(app(ScrapeDispatcher::class)->dispatch($store));
            $this->assertSame('queued',$run->fresh()->status);$this->assertSame(2059,$run->fresh()->imported);
            $this->assertSame($state,$run->fresh()->continuation_state);$this->assertEquals(55,$store->fresh()->next_page);
            $this->assertDatabaseCount('scrape_runs',1);
        }
    }
}
