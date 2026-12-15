<?php
namespace Tests\Feature;

use App\Jobs\ScrapeStore;
use App\Models\{Album,Offer,ScrapeRun,Store};
use App\Services\{CatalogImporter,SalvajeCatalog,ScrapeDispatcher,StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\{RequestException,Response};
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SalvajeCatalogTest extends TestCase
{
    use RefreshDatabase;
    private function store(): Store { return Store::create(['name'=>'Salvaje','url'=>'https://salvajemusicstore.com','platform'=>'shopify','currency'=>'MXN','logo_checked_at'=>now(),'default_format'=>'vinyl']); }
    private function product(int $id,string $title='Artist - Album',bool $available=true): array {
        return ['id'=>$id,'title'=>$title,'vendor'=>'Record Label','handle'=>'disco-'.$id,'variants'=>[['id'=>1000+$id,'title'=>'Default Title','price'=>'1350.50','available'=>$available]]];
    }
    private function client(array $pages,array $collections=[]): void {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($base,$path,$q,$retry)use($pages,$collections){
            $this->assertFalse($retry);
            if($path==='/products.json')return ['products'=>$pages[$q['page']]??[]];
            preg_match('~/collections/([^/]+)/~',$path,$m);return ['products'=>$collections[$m[1]??'']??[]];
        });$this->app->instance(StoreClient::class,$client);
    }
    private function finish(ScrapeRun $run): ScrapeRun {
        for($i=0;$i<30;$i++){app(CatalogImporter::class)->run($run->fresh());$run=$run->fresh();if($run->status!=='queued')return $run;}
        $this->fail('No terminó la extracción.');
    }
    public function test_full_catalogue_continues_past_short_pages_until_empty_and_groups_variants(): void {
        $store=$this->store();$p=$this->product(1,'LUIS ALBERTO SPINETTA - PAN (2XLP)');$p['variants'][]=['id'=>1002,'title'=>'Red Vinyl','price'=>'1400','available'=>true];
        $this->client([1=>[$p],2=>[$this->product(3,'Artist - Album - Part Two (Blue Vinyl)')]]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);$this->assertSame(3,$run->current_page);
        $offers=$store->offers()->with('album')->get()->keyBy('external_id');$this->assertCount(3,$offers);
        $this->assertSame('LUIS ALBERTO SPINETTA',$offers[1001]->album->artist);$this->assertSame('PAN',$offers[1001]->album->title);
        $this->assertSame($offers[1001]->album_id,$offers[1002]->album_id);$this->assertSame('Album - Part Two',$offers[1003]->album->title);
        $this->assertSame('MXN',$offers[1001]->currency);$this->assertEquals(1350.50,$offers[1001]->price);
        $this->assertSame('unknown',$offers[1001]->condition);$this->assertSame('vinyl',$offers[1001]->format);
    }
    public function test_collection_exclusions_and_ambiguous_equipment_override_vinyl_fallback(): void {
        $store=$this->store();$hidden=$this->product(1,'Brand - Model');
        $products=[$hidden,$this->product(2,'pro-ject - cd box E'),$this->product(3,'Weyes Blood - Titanic Rising (Cassette)'),$this->product(4,'Light In The Attic Beanie')];
        $album=Album::create(['artist'=>'Manual','title'=>'Protected','match_key'=>str_repeat('f',64)]);
        $manual=Offer::create(['store_id'=>$store->id,'external_id'=>'1001','title'=>'Previous','album_id'=>$album->id,'reviewed'=>true,'format'=>'vinyl','condition'=>'new','currency'=>'MXN','availability'=>'in_stock','url'=>$store->url.'/products/disco-1']);
        $this->client([1=>$products],['bocinas'=>[$hidden]]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));$this->assertSame('success',$run->status,$run->message);
        foreach($store->offers()->get() as $offer){$this->assertNotNull($offer->excluded_reason);$this->assertFalse($offer->isPublished());}
        $this->assertSame($album->id,$manual->fresh()->album_id);$this->assertTrue($manual->fresh()->reviewed);
    }
    public function test_collection_preorder_is_not_immediate_stock_and_known_sold_out_stays_sold_out(): void {
        $store=$this->store();$preorder=$this->product(1);$sold=$this->product(2,'Artist - Sold Out',false);
        Offer::create(['store_id'=>$store->id,'external_id'=>'1002','title'=>'Previous','format'=>'vinyl','currency'=>'MXN','availability'=>'in_stock','url'=>$store->url.'/products/disco-2']);
        $this->client([1=>[$preorder,$sold]],['preorder'=>[$preorder,$sold]]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));$this->assertSame('success',$run->status,$run->message);
        $this->assertSame('preorder',$store->offers()->where('external_id','1001')->firstOrFail()->availability);
        $this->assertSame('out_of_stock',$store->offers()->where('external_id','1002')->firstOrFail()->availability);
        $source=app(SalvajeCatalog::class)->enrich('Artist - Album',[],"<p>Preventa. Envío en dos meses.</p>");$this->assertTrue($source['salvaje_preorder']);
    }
    public function test_429_preserves_page_and_memberships_and_dispatch_resumes_exhausted_run(): void {
        Queue::fake();$this->freezeTime();$store=$this->store();$store->update(['next_page'=>3]);
        $state=['salvaje_phase'=>count(SalvajeCatalog::COLLECTIONS),'salvaje_product_ids'=>['1'=>true],'salvaje_membership'=>['1'=>['preorder'=>true]]];
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>200,'continuation_state'=>$state]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->times(4)->andThrow(new RequestException(new Response(new \GuzzleHttp\Psr7\Response(429,['Retry-After'=>'120']))));$this->app->instance(StoreClient::class,$client);
        (new ScrapeStore($run->id))->handle(app(CatalogImporter::class));
        $this->assertSame('queued',$run->fresh()->status);$this->assertStringContainsString('Salvaje respondió HTTP 429',$run->fresh()->message);
        Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->delay->equalTo(now()->addSeconds(120)));
        foreach(['queued','queued','failed'] as $status){app(CatalogImporter::class)->run($run->fresh());$this->assertSame($status,$run->fresh()->status);}
        $this->assertSame(200,$run->fresh()->imported);$this->assertEquals(3,$store->fresh()->next_page);
        $this->assertTrue(app(ScrapeDispatcher::class)->dispatch($store));$this->assertDatabaseCount('scrape_runs',1);
        foreach($state as $key=>$value)$this->assertSame($value,$run->fresh()->continuation_state[$key]);
    }
    public function test_repeated_page_or_invalid_response_never_reconciles_absent_offers(): void {
        $store=$this->store();$old=Offer::create(['store_id'=>$store->id,'external_id'=>'old','title'=>'Old','format'=>'vinyl','currency'=>'MXN','availability'=>'in_stock','checked_at'=>now()->subDay(),'url'=>$store->url.'/products/old']);
        $this->client([1=>[$this->product(1)],2=>[$this->product(1)]]);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['salvaje_phase'=>count(SalvajeCatalog::COLLECTIONS)]]);
        $run=$this->finish($run);$this->assertSame('failed',$run->status);$this->assertStringContainsString('repitió',$run->message);
        $this->assertNull($old->fresh()->missing_since);$this->assertSame('in_stock',$old->fresh()->availability);
        $this->assertFalse(SalvajeCatalog::handles('https://salvajemusicstore.com.other.example'));
    }
    public function test_pending_identity_is_not_guessed_from_label_and_description_can_declare_format(): void {
        $source=app(SalvajeCatalog::class)->enrich('Album only',['vendor'=>'Label'],"<p>Formato: CD</p>");
        $this->assertTrue($source['identity_pending']);$this->assertArrayNotHasKey('artist',$source);$this->assertSame('cd',$source['declared_primary_format']);
    }
    public function test_partial_overlap_imports_new_products_but_never_reconciles_absences(): void {
        $store=$this->store();
        $old=Offer::create(['store_id'=>$store->id,'external_id'=>'old','title'=>'Old','format'=>'vinyl','currency'=>'MXN','availability'=>'in_stock','checked_at'=>now()->subDay(),'url'=>$store->url.'/products/old']);
        $this->client([1=>[$this->product(1)],2=>[$this->product(1),$this->product(2)],3=>[$this->product(3)]]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['salvaje_phase'=>count(SalvajeCatalog::COLLECTIONS)]]));
        $this->assertSame('warning',$run->status,$run->message);
        $this->assertSame(4,$run->current_page);$this->assertSame(3,$run->imported);
        $this->assertSame(1,$run->continuation_state['pagination_overlaps']);
        $this->assertSame(3,$store->offers()->whereIn('external_id',['1001','1002','1003'])->count());
        $this->assertNull($old->fresh()->missing_since);$this->assertSame('in_stock',$old->fresh()->availability);
    }
}
