<?php
namespace Tests\Feature;

use App\Jobs\ScrapeStore;
use App\Models\{Album,Offer,ScrapeRun,Store};
use App\Services\{CatalogImporter,EmmaCatalog,MusiclabCatalog,ProductNormalizer,ScrapeDispatcher,SelectoBeatsCatalog,StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\{RequestException,Response};
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SelectoBeatsCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function store(): Store
    {
        return Store::create(['name'=>'Selecto Beats','platform'=>'shopify','url'=>'https://selectobeats.mx','currency'=>'MXN','default_condition'=>'new','logo_checked_at'=>now()]);
    }

    private function product(int $id,string $title='Cybotron – Clear',bool $available=true): array
    {
        return ['id'=>$id,'title'=>$title,'vendor'=>'Fantasy Records','product_type'=>'','handle'=>'disco-'.$id,'variants'=>[['id'=>$id+1000,'title'=>'Default Title','price'=>'599.50','available'=>$available]]];
    }

    private function html(string $grade='Mint (M)',string $sleeve='Near Mint (NM)'): string
    {
        return '<h1>Producto</h1><h2>Ficha discográfica</h2><p>Formato: Vinilo, 12", 33 ⅓ RPM, Reedición</p><h2>Condición del vinilo</h2><p>Disco: '.$grade.'</p><p>Funda: '.$sleeve.'</p>';
    }

    private function client(array $products,array $collections=[],array $grades=[]): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($base,$path,$query,$retry)use($products,$collections){
            $this->assertFalse($retry);$this->assertSame('https://selectobeats.mx',$base);
            if($path==='/products.json'){$this->assertSame(10,$query['limit']);return ['products'=>$products];}
            preg_match('~/collections/([^/]+)/~',$path,$m);return ['products'=>$collections[$m[1]??'']??[]];
        });
        $client->shouldReceive('html')->andReturnUsing(function($base,$path,$query,$retry)use($grades){$this->assertFalse($retry);return $this->html($grades[$path]??'Mint (M)');});
        $this->app->instance(StoreClient::class,$client);
    }

    private function finish(ScrapeRun $run): ScrapeRun
    {
        for($i=0;$i<8;$i++){
            app(CatalogImporter::class)->run($run->fresh());$run=$run->fresh();
            if($run->status!=='queued')return $run;
        }
        $this->fail('La extracción no terminó.');
    }

    public function test_disc_mint_is_new_near_mint_is_used_and_sleeve_grade_is_not_used_for_condition(): void
    {
        $resolver=app(SelectoBeatsCatalog::class);
        foreach(['Mint (M)'=>'new','M'=>'new','Mint'=>'new','Near Mint (NM)'=>'used','NM'=>'used','Very Good Plus (VG+)'=>'used','VG+'=>'used','Good (G)'=>'used'] as $grade=>$condition){
            $detail=$resolver->detail($this->html($grade,'Mint (M)'));
            $source=$resolver->enrich('Cybotron – Clear',['selecto_detail'=>$detail,'selecto_collections'=>['vinilos-usados']]);
            $this->assertSame($condition,$source['selecto_condition'],$grade);
        }
        $detail=$resolver->detail($this->html('Mint (M)','Very Good (VG)'));
        $source=$resolver->enrich('Cybotron – Clear',['selecto_detail'=>$detail]);
        $this->assertSame('new',$source['selecto_condition']);$this->assertSame('Very Good (VG)',$source['selecto_sleeve_grade']);
        $source=$resolver->enrich('Artist - Album',[],"Funda: Mint (M)\nDescripción sin grado de disco.");
        $this->assertSame('unknown',$source['selecto_condition']);
        foreach(['M-','Mint Minus','Mint (M) / Near Mint (NM)'] as $grade){
            $source=$resolver->enrich('Artist - Album',['selecto_detail'=>['disc_grade'=>$grade]]);
            $this->assertSame('unknown',$source['selecto_condition']);
        }
    }

    public function test_policy_is_scoped_to_selecto_and_ignores_mint_in_album_names_or_prose(): void
    {
        $source=app(SelectoBeatsCatalog::class)->enrich('Mint Condition - Album',[],"Este álbum suena como nuevo.\nUna reedición de gran calidad.");
        $this->assertSame('unknown',$source['selecto_condition']);
        $source=app(EmmaCatalog::class)->enrich('Artist - Album',[],"Disco: Mint (M)");
        $this->assertSame('unknown',$source['emma_condition']);
        $source=app(MusiclabCatalog::class)->enrich('Artist - Album',[]);
        $this->assertArrayNotHasKey('selecto_condition',$source);
        $this->assertFalse(SelectoBeatsCatalog::handles('https://selectobeats.mx.other.example'));
    }

    public function test_import_reads_metafield_grading_keeps_label_separate_and_groups_variants(): void
    {
        $store=$this->store();$product=$this->product(1,'Inta-City – Runnin’ Outta Time / Journey To The Sun (Remixes)');
        $product['variants'][]=['id'=>1002,'title'=>'White Vinyl','price'=>'650','available'=>true];
        $this->client([$product]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $offers=$store->offers()->with('album')->get()->keyBy('external_id');
        $this->assertSame('Inta-City',$offers[1001]->album->artist);
        $this->assertSame('Runnin’ Outta Time / Journey To The Sun (Remixes)',$offers[1001]->album->title);
        $this->assertSame($offers[1001]->album_id,$offers[1002]->album_id);
        $this->assertSame('new',$offers[1001]->condition);$this->assertSame('vinyl',$offers[1001]->format);
        $this->assertSame('Fantasy Records',$offers[1001]->source_metadata['vendor']);
        $this->assertSame('MXN',$offers[1001]->currency);$this->assertEquals(599.50,$offers[1001]->price);
        $this->assertTrue($offers[1001]->isPublished());
    }

    public function test_preorders_used_records_and_gift_cards_have_separate_policies(): void
    {
        $store=$this->store();$used=$this->product(1);$preorder=$this->product(2,'Artist - Preorder Album');
        $gift=$this->product(3,'Tarjeta de regalo Selecto Beats');$gift['gift_card']=true;
        $this->client([$used,$preorder,$gift],['vinilos-usados'=>[$used],'preventas'=>[$preorder]],['/products/disco-1'=>'Near Mint (NM)']);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $offers=$store->offers()->get()->keyBy('external_id');
        $this->assertSame('used',$offers[1001]->condition);$this->assertTrue($offers[1001]->isPublished());
        $this->assertSame('preorder',$offers[1002]->availability);$this->assertFalse($offers[1002]->isPublished());
        $this->assertNotNull($offers[1003]->excluded_reason);$this->assertFalse($offers[1003]->isPublished());
    }

    public function test_manual_identity_and_condition_survive_and_a_gift_card_is_unpublished(): void
    {
        $store=$this->store();$album=Album::create(['artist'=>'Manual','title'=>'Protected','match_key'=>str_repeat('e',64)]);
        foreach([1001,1002] as $id)Offer::create(['store_id'=>$store->id,'external_id'=>(string)$id,'album_id'=>$album->id,'title'=>'Previous','reviewed'=>true,'format'=>'vinyl','condition'=>'used','currency'=>'MXN','availability'=>'in_stock','url'=>$store->url.'/products/disco']);
        $this->client([$this->product(1),$this->product(2,'Gift Card')]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $manual=$store->offers()->where('external_id','1001')->firstOrFail();$gift=$store->offers()->where('external_id','1002')->firstOrFail();
        $this->assertSame($album->id,$manual->album_id);$this->assertSame('used',$manual->condition);
        $this->assertSame($album->id,$gift->album_id);$this->assertNotNull($gift->excluded_reason);$this->assertFalse($gift->isPublished());
    }

    public function test_429_from_product_html_preserves_the_page_and_retries_after_server_delay(): void
    {
        Queue::fake();$this->freezeTime();$store=$this->store();$store->update(['next_page'=>3]);
        $state=['selecto_phase'=>2,'selecto_product_ids'=>['previous'=>true]];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>20,'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn(['products'=>[$this->product(1)]]);
        $client->shouldReceive('html')->once()->andThrow(new RequestException(new Response(new \GuzzleHttp\Psr7\Response(429,['Retry-After'=>'120']))));
        $this->app->instance(StoreClient::class,$client);
        (new ScrapeStore($run->id))->handle(app(CatalogImporter::class));
        $this->assertSame('queued',$run->fresh()->status);$this->assertSame(20,$run->fresh()->imported);
        $this->assertSame($state['selecto_product_ids'],$run->fresh()->continuation_state['selecto_product_ids']);
        $this->assertEquals(3,$store->fresh()->next_page);$this->assertDatabaseCount('offers',0);
        $this->assertStringContainsString('Selecto Beats respondió HTTP 429',$run->fresh()->message);
        Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->delay->equalTo(now()->addSeconds(120)));
    }

    public function test_repeated_429_exhausts_retries_then_extract_resumes_same_execution(): void
    {
        Queue::fake();$store=$this->store();$state=['selecto_phase'=>1,'selecto_membership'=>['1'=>['vinilos-usados'=>true]]];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->times(4)->andThrow(new \RuntimeException('La tienda respondió HTTP 429. Reintenta después.'));$this->app->instance(StoreClient::class,$client);
        foreach(['queued','queued','queued','failed'] as $status){app(CatalogImporter::class)->run($run->fresh());$this->assertSame($status,$run->fresh()->status);}
        $this->assertTrue(app(ScrapeDispatcher::class)->dispatch($store));$this->assertDatabaseCount('scrape_runs',1);
        $this->assertSame($state['selecto_membership'],$run->fresh()->continuation_state['selecto_membership']);
        $this->assertArrayNotHasKey('musiclab_retries',$run->fresh()->continuation_state);
    }

    public function test_ten_products_checkpoint_and_repeated_next_page_does_not_hide_absences(): void
    {
        $store=$this->store();$products=array_map(fn($id)=>$this->product($id,'Artist - Album '.$id),range(1,10));$this->client($products);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['selecto_phase'=>2]]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->fresh()->status);$this->assertSame(10,$run->fresh()->imported);$this->assertEquals(2,$store->fresh()->next_page);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('failed',$run->fresh()->status);$this->assertSame(0,$store->offers()->whereNotNull('missing_since')->count());
    }

    public function test_grading_embedded_in_body_does_not_need_an_extra_detail_request(): void
    {
        $product=$this->product(1);$product['body_html']=$this->html();
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn(['products'=>[$product]]);$client->shouldNotReceive('html');
        $batch=(new SelectoBeatsCatalog($client))->page('https://selectobeats.mx',1,['selecto_phase'=>2]);
        $this->assertSame('Mint (M)',$batch['products'][0]['_selecto_detail']['disc_grade']);
    }
}
