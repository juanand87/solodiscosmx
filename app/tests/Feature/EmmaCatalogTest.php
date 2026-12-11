<?php
namespace Tests\Feature;

use App\Jobs\ScrapeStore;
use App\Models\{Album,Offer,ScrapeRun,Store};
use App\Services\{CatalogImporter,EmmaCatalog,ProductNormalizer,ScrapeDispatcher,StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\{RequestException,Response};
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmmaCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function store(): Store
    {
        return Store::create(['name'=>'Emma','platform'=>'shopify','url'=>'https://emmarecordstore.com','currency'=>'MXN','logo_checked_at'=>now(),'default_format'=>'vinyl','default_condition'=>'new']);
    }

    private function product(int $id,string $title,string $description='',bool $available=true): array
    {
        return ['id'=>$id,'title'=>$title,'body_html'=>$description,'product_type'=>'','vendor'=>'Emma Record Store','handle'=>'disco-'.$id,
            'variants'=>[['id'=>1000+$id,'title'=>'Default Title','price'=>'950.50','available'=>$available]]];
    }

    private function client(array $products,array $collections=[]): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($base,$path,$query,$retry)use($products,$collections){
            $this->assertSame('https://emmarecordstore.com',$base);$this->assertFalse($retry);
            if($path==='/products.json')return ['products'=>$products];
            preg_match('~/collections/([^/]+)/products.json~',$path,$m);
            return ['products'=>$collections[$m[1]??'']??[]];
        });$this->app->instance(StoreClient::class,$client);
    }

    private function finish(ScrapeRun $run): ScrapeRun
    {
        for($i=0;$i<12;$i++){
            app(CatalogImporter::class)->run($run->fresh());$run=$run->fresh();
            if($run->status!=='queued')return $run;
        }
        $this->fail('La extracción no terminó.');
    }

    public function test_new_used_cd_and_preorders_are_classified_independently_of_store_fallbacks(): void
    {
        $store=$this->store();
        $new=$this->product(1,'Royal Blood - How Did We Get So Dark?','<p>Nuevo. LP sencillo en vinil negro.</p>');
        $used=$this->product(2,'Café Tacuba - El Objeto Antes Llamado Disco','<p>Seminuevo. LP sencillo.</p>');
        $cd=$this->product(3,'Jesse y Joy - Electricidad','<p>Seminuevo. CD sencillo.</p>');
        $preorder=$this->product(4,'Harry Styles - Kiss All the Time, Disco Occasionally','<p>Nuevo. LP sencillo en vinil color negro.</p><p>Preventa. Se envía a finales de Marzo 2026.</p>');
        $unknown=$this->product(5,'Artist - Unknown condition (CD)');
        $this->client([$new,$used,$cd,$preorder,$unknown],['catalogo'=>[$new],'pre-owned'=>[$used],'preventa'=>[$preorder]]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $offers=$store->offers()->with('album')->get()->keyBy('external_id');
        $this->assertSame('new',$offers[1001]->condition);$this->assertSame('used',$offers[1002]->condition);$this->assertSame('used',$offers[1003]->condition);
        $this->assertSame('cd',$offers[1003]->format);$this->assertSame('vinyl',$offers[1001]->format);
        $this->assertSame('Café Tacuba',$offers[1002]->album->artist);
        $this->assertSame('El Objeto Antes Llamado Disco',$offers[1002]->album->title);
        $this->assertSame('preorder',$offers[1004]->availability);$this->assertFalse($offers[1004]->isPublished());
        $this->assertTrue($offers[1001]->isPublished());$this->assertTrue($offers[1003]->isPublished());
        $this->assertSame('unknown',$offers[1005]->condition);$this->assertEquals(950.50,$offers[1003]->price);$this->assertSame('MXN',$offers[1003]->currency);
    }

    public function test_cassettes_and_audio_equipment_are_excluded_even_when_available_and_reviewed(): void
    {
        $store=$this->store();
        $tape=$this->product(1,'Artist - Album','<p>Seminuevo. Cassette.</p>');
        $equipment=$this->product(2,'Audio Technica - AT-LP60X');
        $album=Album::create(['artist'=>'Manual','title'=>'Protected','match_key'=>str_repeat('c',64)]);
        $old=Offer::create(['store_id'=>$store->id,'external_id'=>'1002','title'=>$equipment['title'],'format'=>'vinyl','album_id'=>$album->id,'reviewed'=>true,'condition'=>'new','availability'=>'in_stock','currency'=>'MXN','url'=>$store->url.'/products/disco-2']);
        $this->client([$tape,$equipment],['tornamesas'=>[$equipment]]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertNotNull($old->fresh()->excluded_reason);$this->assertSame($album->id,$old->fresh()->album_id);$this->assertFalse($old->fresh()->isPublished());
        $this->assertNotNull($store->offers()->where('external_id','1001')->firstOrFail()->excluded_reason);
    }

    public function test_conflicting_conditions_stay_unknown_and_collection_membership_does_not_guess_cd(): void
    {
        $source=app(EmmaCatalog::class)->enrich('Artist - Album',['product_title'=>'Artist - Album','emma_collections'=>['catalogo','pre-owned','cds-cassettes']]);
        $this->assertSame('unknown',$source['emma_condition']);$this->assertArrayNotHasKey('declared_primary_format',$source);
        $this->assertArrayNotHasKey('catalog_exclusion',$source);
        $source=app(EmmaCatalog::class)->enrich('Artist - Album',[],"Nuevo. LP sencillo.\nUsado. Portada VG+");
        $this->assertSame('unknown',$source['emma_condition']);
    }

    public function test_soundtrack_titles_require_an_explicit_artist_and_album_subtitles_and_editions_are_preserved_correctly(): void
    {
        $resolver=app(EmmaCatalog::class);
        $source=$resolver->enrich('Amores Perros - Soundtrack y Música Inspirada en la Película',['product_title'=>'Amores Perros - Soundtrack y Música Inspirada en la Película']);
        $this->assertTrue($source['identity_pending']);$this->assertArrayNotHasKey('artist',$source);
        $source=$resolver->enrich('Amores Perros - Soundtrack',[],"Artista: Varios Artistas\nNuevo. CD sencillo.");
        $this->assertSame('Varios Artistas',$source['artist']);$this->assertFalse($source['identity_pending']);
        $source=$resolver->enrich('Various Artists - Marie Antoinette (Original Motion Picture Soundtrack) Limited 2XLP',['product_title'=>'Various Artists - Marie Antoinette (Original Motion Picture Soundtrack) Limited 2XLP']);
        $this->assertSame('Various Artists',$source['artist']);$this->assertFalse($source['identity_pending']);
        $this->assertSame('Marie Antoinette (Original Motion Picture Soundtrack)',$source['album']);
        $this->assertTrue($resolver->enrich("The Great Gatsby - Music From Baz Luhrmann's",[])['identity_pending']);
        $source=$resolver->enrich('Artist - Album - Part Two (Blue Vinyl)',['product_title'=>'Artist - Album - Part Two (Blue Vinyl)','variant_title'=>'Red Vinyl']);
        $this->assertSame('Album - Part Two',$source['album']);
        $this->assertFalse(EmmaCatalog::handles('https://emmarecordstore.com.evil.example'));
    }

    public function test_manual_identity_and_condition_survive_but_sold_out_preorder_does_not_become_available(): void
    {
        $store=$this->store();$album=Album::create(['artist'=>'Manual','title'=>'Protected','match_key'=>str_repeat('d',64)]);
        $offer=Offer::create(['store_id'=>$store->id,'external_id'=>'1001','album_id'=>$album->id,'title'=>'Previous','reviewed'=>true,'format'=>'cd','condition'=>'used','availability'=>'in_stock','currency'=>'MXN','url'=>$store->url.'/products/disco-1']);
        $product=$this->product(1,'Artist - Album (CD)','<p>Nuevo. CD sencillo.</p><p>Preventa.</p>',false);
        $this->client([$product],['catalogo'=>[$product],'preventa'=>[$product]]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertSame($album->id,$offer->fresh()->album_id);$this->assertSame('used',$offer->fresh()->condition);$this->assertSame('cd',$offer->fresh()->format);
        $this->assertSame('out_of_stock',$offer->fresh()->availability);$this->assertFalse($offer->fresh()->isPublished());
    }

    public function test_429_during_collection_preparation_preserves_condition_index_and_uses_retry_after(): void
    {
        Queue::fake();$this->freezeTime();$store=$this->store();
        $state=['emma_phase'=>1,'emma_collection_page'=>2,'emma_membership'=>['1'=>['catalogo'=>true]]];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>200,'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->withArgs(fn($b,$p,$q,$r)=>$p==='/collections/pre-owned/products.json' && $q['page']===2 && $r===false)->once()->andThrow(new RequestException(new Response(new \GuzzleHttp\Psr7\Response(429,['Retry-After'=>'150']))));
        $this->app->instance(StoreClient::class,$client);
        (new ScrapeStore($run->id))->handle(app(CatalogImporter::class));
        $this->assertSame('queued',$run->fresh()->status);$this->assertSame(200,$run->fresh()->imported);
        $this->assertSame($state['emma_membership'],$run->fresh()->continuation_state['emma_membership']);
        $this->assertSame(2,$run->fresh()->continuation_state['emma_collection_page']);
        $this->assertStringContainsString('Emma respondió HTTP 429',$run->fresh()->message);
        Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->delay->equalTo(now()->addSeconds(150)));
    }

    public function test_repeated_429_stops_then_extract_resumes_without_reimporting_previous_pages(): void
    {
        Queue::fake();$store=$this->store();$store->update(['next_page'=>4]);
        $state=['emma_phase'=>count(EmmaCatalog::COLLECTIONS),'emma_product_ids'=>['1'=>true]];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>300,'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->times(4)->andThrow(new \RuntimeException('La tienda respondió HTTP 429. Puedes reintentar después.'));$this->app->instance(StoreClient::class,$client);
        foreach(['queued','queued','queued','failed'] as $status){app(CatalogImporter::class)->run($run->fresh());$this->assertSame($status,$run->fresh()->status);}
        $this->assertEquals(4,$store->fresh()->next_page);$this->assertSame(300,$run->fresh()->imported);
        $this->assertTrue(app(ScrapeDispatcher::class)->dispatch($store));$this->assertDatabaseCount('scrape_runs',1);
        foreach($state as $key=>$value)$this->assertSame($value,$run->fresh()->continuation_state[$key]);
        $this->assertArrayNotHasKey('musiclab_retries',$run->fresh()->continuation_state);
    }

    public function test_repeated_catalogue_pages_fail_without_reconciling_absences(): void
    {
        $store=$this->store();$store->update(['next_page'=>2]);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['emma_phase'=>count(EmmaCatalog::COLLECTIONS),'emma_product_ids'=>['1'=>true]]]);
        $old=Offer::create(['store_id'=>$store->id,'external_id'=>'1001','title'=>'Artist - Album','format'=>'cd','currency'=>'MXN','availability'=>'in_stock','url'=>$store->url.'/products/disco-1','checked_at'=>now()->subDay()]);
        $this->client([$this->product(1,'Artist - Album (CD)')]);app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertNull($old->fresh()->missing_since);
    }

    public function test_full_pages_checkpoint_and_nonpreorder_albums_with_preventa_in_prose_are_not_misclassified(): void
    {
        $store=$this->store();$products=[];
        for($i=1;$i<=100;$i++)$products[]=$this->product($i,'Artist - Album '.$i.' (CD)','<p>Nuevo. CD sencillo.</p><p>Esta edición no es preventa.</p>');
        $this->client($products);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['emma_phase'=>count(EmmaCatalog::COLLECTIONS)]]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->fresh()->status);$this->assertEquals(2,$store->fresh()->next_page);
        $this->assertSame(100,$run->fresh()->imported);$this->assertCount(100,$run->fresh()->continuation_state['emma_product_ids']);
        $this->assertSame('in_stock',$store->offers()->firstOrFail()->availability);
    }
}
