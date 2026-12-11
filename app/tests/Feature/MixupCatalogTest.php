<?php

namespace Tests\Feature;

use App\Models\{Album, Offer, ScrapeRun, Store, User};
use App\Services\{CatalogImporter, MixupCatalog, ProductNormalizer, StockAvailabilityVerifier, StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MixupCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $id=1, string $title='El Silencio (Picture Disc) - (Vinil) - Caifanes', string $format='vinyl', bool $available=true): array
    {
        return ['productId'=>(string)$id, 'productName'=>$title, 'link'=>MixupCatalog::URL.'/album-'.$id.'/p', 'categories'=>[$format==='cd'?'/Cd/':'/Vinil/'],
            'brand'=>'MIXUP', 'description'=>'Descripción del disco', 'items'=>[['itemId'=>(string)($id+100), 'ean'=>'SNYL504386.2', 'images'=>[['imageUrl'=>'https://mixupmx.vtexassets.com/disco.jpg']],
                'sellers'=>[['sellerId'=>'1', 'commertialOffer'=>['Price'=>859.50, 'ListPrice'=>999, 'AvailableQuantity'=>$available?99999:0, 'Installments'=>[['Value'=>95.50]]]]]]]];
    }

    private function store(): Store
    {
        return Store::create(['name'=>'Mixup', 'url'=>MixupCatalog::URL, 'platform'=>'mixup', 'currency'=>'MXN', 'default_condition'=>'unknown', 'logo_checked_at'=>now()]);
    }

    private function client(array $cd, array $vinyl): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($base, $path, $query=[]) use($cd, $vinyl) {
            $this->assertSame(MixupCatalog::URL, $base);
            if(str_contains($path,'/facets/'))return ['facets'=>[['key'=>'brand','values'=>[['name'=>'MIXUP','value'=>'mixup'],['name'=>'Importado','value'=>'importado']]]]];
            $products=str_contains($path, '/cd')?$cd:$vinyl;
            if(str_contains($path, '/intelligent-search/')) return ['recordsFiltered'=>count($products), 'products'=>$products, 'pagination'=>['perPage'=>$query['count'], 'current'=>['index'=>$query['page']]]];
            return $products;
        });
        $this->app->instance(StoreClient::class, $client);
    }

    private function finish(ScrapeRun $run): ScrapeRun
    {
        for($attempt=0;$attempt<8;$attempt++) {
            app(CatalogImporter::class)->run($run->fresh());
            $run=$run->fresh();
            if($run->status!=='queued') return $run;
        }
        $this->fail('La extracción no terminó.');
    }

    public function test_title_patterns_preserve_internal_hyphens_and_do_not_use_brand_as_artist(): void
    {
        $connector=app(MixupCatalog::class);
        foreach([
            ['Spiritual Jazz - West Coast - (Vinil) - V/A', 'V/A', 'Spiritual Jazz - West Coast'],
            ['Album - Part Two - (Cd) - Artist - Ensemble', 'Artist - Ensemble', 'Album - Part Two'],
            ['Thriller Cd - Michael Jackson', 'Michael Jackson', 'Thriller'],
            ['10 Seconds Vol 1 Vinil - A-Trak', 'A-Trak', '10 Seconds Vol 1'],
            ['Abbey Road Anniversary - Beatles', 'Beatles', 'Abbey Road Anniversary'],
        ] as [$title,$artist,$album]) {
            $offer=$connector->product($this->product(1,$title), 'vinyl')[0];
            $parsed=app(ProductNormalizer::class)->parse($offer['title'],$offer['metadata'],'unknown',$offer['source']);
            $this->assertSame($artist,$parsed['artist']);
            $this->assertSame($album,$parsed['album']);
            $this->assertSame('new',$parsed['condition']);
        }
        $pending=$connector->product($this->product(1,'Album without artist'), 'vinyl')[0];
        $this->assertTrue($pending['source']['identity_pending']);
        $this->assertArrayNotHasKey('artist',$pending['source']);
        $this->assertTrue($connector->product($this->product(1,'Album - Part Two - Artist'), 'vinyl')[0]['source']['identity_pending']);
    }

    public function test_import_resumes_between_departments_imports_new_cd_and_vinyl_and_preserves_manual_identity(): void
    {
        $store=$this->store();
        $manual=Album::create(['artist'=>'Manual','title'=>'Protected','match_key'=>str_repeat('a',64)]);
        Offer::create(['store_id'=>$store->id,'external_id'=>'103','album_id'=>$manual->id,'title'=>'Previous','reviewed'=>true,'format'=>'vinyl','condition'=>'new','availability'=>'in_stock','currency'=>'MXN','url'=>MixupCatalog::URL.'/album-3/p']);
        $this->client([$this->product(1,'Thriller Cd - Michael Jackson','cd')], [$this->product(2), $this->product(3,'Another Album - (Vinil) - Artist','vinyl',false),$this->product(4,'Unavailable - (Vinil) - Artist','vinyl',false)]);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->fresh()->status);
        $this->assertSame(1,$run->fresh()->continuation_state['mixup_collection']);
        $this->assertSame(1,$store->offers()->where('checked_at','>=',$run->fresh()->started_at)->count());
        $run=$this->finish($run);
        $this->assertSame('success',$run->status,$run->message);
        $cd=$store->offers()->where('external_id','101')->firstOrFail();
        $vinyl=$store->offers()->where('external_id','102')->firstOrFail();
        $this->assertSame('cd',$cd->format);$this->assertSame('vinyl',$vinyl->format);
        $this->assertSame('Michael Jackson',$cd->album->artist);$this->assertSame('Thriller',$cd->album->title);
        $this->assertSame('Caifanes',$vinyl->album->artist);$this->assertSame('El Silencio',$vinyl->album->title);
        $this->assertSame('new',$cd->condition);$this->assertSame('new',$vinyl->condition);
        $this->assertEquals(859.50,$vinyl->price);$this->assertSame('MXN',$vinyl->currency);
        $this->assertNull($vinyl->source_metadata['reported_stock_quantity']);
        $this->assertNotSame('reported',$vinyl->stock_quantity_source);
        $this->assertNull($vinyl->source_metadata['barcode']);
        $this->assertTrue($cd->isPublished());$this->assertTrue($vinyl->isPublished());
        $reviewed=$store->offers()->where('external_id','103')->firstOrFail();
        $this->assertSame($manual->id,$reviewed->album_id);$this->assertSame('out_of_stock',$reviewed->availability);
        $this->assertFalse($store->offers()->where('external_id','104')->exists());
    }

    public function test_large_department_is_split_with_disjoint_cent_ranges_before_reading_products(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($b,$p,$q) {
            if(str_contains($p,'/facets/'))return ['facets'=>[['key'=>'brand','values'=>[['name'=>'MIXUP','value'=>'mixup']]]]];
            $total=str_contains($p,'/price/0.00:1000.00')?3600:(str_contains($p,'/price/1000.01:999999.99')?2400:6000);
            return ['recordsFiltered'=>$total];
        });
        $batch=(new MixupCatalog($client))->page(MixupCatalog::URL,0,1);
        $this->assertSame([],$batch['products']);$this->assertTrue($batch['has_next']);
        $this->assertSame(100000,$batch['cursor']['queue'][0]['high']);
        $this->assertSame(100001,$batch['cursor']['queue'][1]['low']);
        $this->assertSame(6000,array_sum(array_column($batch['cursor']['queue'],'total')));
    }

    public function test_partition_steps_are_queued_without_finishing_or_hiding_existing_offers(): void
    {
        $store=$this->store();
        $old=Offer::create(['store_id'=>$store->id,'external_id'=>'old','title'=>'Old','format'=>'cd','currency'=>'MXN','availability'=>'in_stock','checked_at'=>now()->subDays(2),'url'=>MixupCatalog::URL.'/old/p']);
        $connector=\Mockery::mock(MixupCatalog::class);
        $cursor=['total'=>3000,'queue'=>[['low'=>0,'high'=>100000,'total'=>1800,'offset'=>0]]];
        $connector->shouldReceive('page')->once()->andReturn(['products'=>[],'total'=>3000,'has_next'=>true,'category'=>'CD','cursor'=>$cursor]);
        $this->app->instance(MixupCatalog::class,$connector);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->fresh()->status);
        $this->assertSame($cursor,$run->fresh()->continuation_state['mixup_cursor']);
        $this->assertNull($old->fresh()->missing_since);
    }

    public function test_leaf_page_cursor_resumes_at_the_next_hundred_products(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($b,$p,$q){
            $this->assertSame(100,$q['count']);$this->assertSame('name:asc',$q['sort']);
            $products=$q['page']===1?array_map(fn($id)=>$this->product($id),range(1,100)):array_map(fn($id)=>$this->product($id),range(101,151));
            return ['recordsFiltered'=>151,'products'=>$products,'pagination'=>['perPage'=>100,'current'=>['index'=>$q['page']]]];
        });
        $connector=new MixupCatalog($client);
        $cursor=['total'=>151,'queue'=>[['low'=>0,'high'=>50000,'total'=>151,'offset'=>0]]];
        $first=$connector->page(MixupCatalog::URL,1,1,$cursor);
        $this->assertCount(100,$first['products']);$this->assertTrue($first['has_next']);
        $this->assertSame(100,$first['cursor']['queue'][0]['offset']);
        $last=$connector->page(MixupCatalog::URL,1,2,$first['cursor']);
        $this->assertCount(51,$last['products']);$this->assertFalse($last['has_next']);
        $this->assertSame('251',$last['products'][50]['id']);
    }

    public function test_empty_cd_department_does_not_skip_vinyl(): void
    {
        $store=$this->store();$this->client([],[$this->product()]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertSame('vinyl',$store->offers()->firstOrFail()->format);
    }

    public function test_same_price_above_five_thousand_is_read_in_disjoint_alphabetical_halves(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $connector=new MixupCatalog($client);
        $batch=$connector->page(MixupCatalog::URL,0,1,['total'=>6001,'queue'=>[['low'=>44600,'high'=>44600,'total'=>6001,'offset'=>0]]]);
        $this->assertTrue($batch['has_next']);$this->assertSame([],$batch['products']);
        $this->assertSame(3001,$batch['cursor']['queue'][0]['take']);$this->assertSame('name:asc',$batch['cursor']['queue'][0]['order']);
        $this->assertSame(3000,$batch['cursor']['queue'][1]['take']);$this->assertSame('name:desc',$batch['cursor']['queue'][1]['order']);
        $cursor=$batch['cursor'];$cursor['queue'][0]['offset']=3000;
        $client->shouldReceive('get')->withArgs(fn($b,$p,$q)=>$q['page']===31 && $q['sort']==='name:asc' && $q['count']===100)->once()->andReturn([
            'recordsFiltered'=>6001,'products'=>array_map(fn($id)=>$this->product($id,'Album - (Cd) - Artist','cd'),range(3001,3100)),
            'pagination'=>['perPage'=>100,'current'=>['index'=>31]],
        ]);
        $lastAscending=$connector->page(MixupCatalog::URL,0,2,$cursor);
        $this->assertCount(1,$lastAscending['products']);
        $this->assertSame('name:desc',$lastAscending['cursor']['queue'][0]['order']);
        $this->assertSame(0,$lastAscending['cursor']['queue'][0]['offset']);
    }

    public function test_intelligent_search_relative_links_and_preorder_properties_are_supported(): void
    {
        $p=$this->product();$p['link']='/album-1/p';$p['properties']=[['originalName'=>'esPreventa','values'=>['26/02/2027']]];
        $offer=app(MixupCatalog::class)->product($p,'vinyl')[0];
        $this->assertSame(MixupCatalog::URL.'/album-1/p',$offer['url']);
        $this->assertSame('preorder',$offer['availability']);
        $this->assertSame('26/02/2027',$offer['source']['preorder_date']);
        $this->assertNull($offer['source']['reported_stock_quantity']);
    }

    public function test_changing_partition_total_stops_before_reading_any_products(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->once()->andReturn(['recordsFiltered'=>49]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cambió el total');
        (new MixupCatalog($client))->page(MixupCatalog::URL,0,1,['total'=>50,'queue'=>[['low'=>0,'high'=>50000,'total'=>50,'offset'=>0]]]);
    }

    public function test_records_outside_the_priced_catalogue_are_reported_in_the_final_result(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($b,$p,$q){
            if(str_contains($p,'/facets/'))return ['facets'=>[['key'=>'brand','values'=>[['name'=>'MIXUP','value'=>'mixup']]]]];
            $cd=str_contains($p,'/category-1/cd');
            $total=$cd?(str_contains($p,'/price/')?99:100):0;
            $products=$q['count']===100 && $cd?array_map(fn($id)=>$this->product($id,'Album '.$id.' - (Cd) - Artist','cd'),range(1,99)):[];
            return ['recordsFiltered'=>$total,'products'=>$products,'pagination'=>['perPage'=>$q['count'],'current'=>['index'=>$q['page']]]];
        });
        $this->app->instance(StoreClient::class,$client);
        $store=$this->store();$run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertStringContainsString('1 registros fuera del catálogo con precio consultable',$run->message);
        $this->assertSame(99,$store->offers()->count());
    }

    public function test_large_discrepancies_between_department_and_priced_catalogue_stop_the_cycle(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->times(3)->andReturn(['facets'=>[['key'=>'brand','values'=>[['name'=>'MIXUP','value'=>'mixup']]]]],['recordsFiltered'=>100],['recordsFiltered'=>50]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no cubren el catálogo esperado');
        (new MixupCatalog($client))->page(MixupCatalog::URL,0,1);
    }

    public function test_short_or_truncated_pages_fail_without_reconciling_absences(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(fn($b,$p,$q)=>str_contains($p,'/facets/')?['facets'=>[['key'=>'brand','values'=>[['name'=>'MIXUP','value'=>'mixup']]]]]:['recordsFiltered'=>2,'products'=>[$this->product()],'pagination'=>['perPage'=>$q['count'],'current'=>['index'=>$q['page']]]]);
        $this->app->instance(StoreClient::class,$client);
        $store=$this->store();
        $old=Offer::create(['store_id'=>$store->id,'external_id'=>'old','title'=>'Old','format'=>'cd','currency'=>'MXN','availability'=>'in_stock','checked_at'=>now()->subDays(2),'url'=>MixupCatalog::URL.'/old/p']);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertStringContainsString('incompleta',$run->fresh()->message);
        $this->assertNull($old->fresh()->missing_since);$this->assertSame('in_stock',$old->fresh()->availability);
    }

    public function test_repeated_skus_between_pages_stop_the_cycle(): void
    {
        $store=$this->store();$this->client([$this->product(1,'Album - (Cd) - Artist','cd')],[]);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['mixup_policy_version'=>MixupCatalog::POLICY_VERSION,'mixup_ids'=>['101'=>true]]]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertStringContainsString('repitió',$run->fresh()->message);
    }

    public function test_preorders_and_invalid_barcodes_are_not_treated_as_available_stock_or_gtins(): void
    {
        $p=$this->product();$p['esPreventa']=['26/02/2027'];
        $offer=app(MixupCatalog::class)->product($p,'vinyl')[0];
        $this->assertSame('preorder',$offer['availability']);$this->assertNull($offer['source']['barcode']);
        $p['items'][0]['sellers'][0]['commertialOffer']['IsAvailable']=false;
        $this->assertSame('out_of_stock',app(MixupCatalog::class)->product($p,'vinyl')[0]['availability']);
    }

    public function test_unrecognized_titles_remain_pending_and_warn_after_both_departments(): void
    {
        $store=$this->store();$this->client([$this->product(1,'Unclear album title','cd')],[]);
        $run=$this->finish(ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertSame('warning',$run->status);$this->assertStringContainsString('sin artista verificable',$run->message);
        $offer=$store->offers()->firstOrFail();$this->assertNull($offer->album_id);$this->assertFalse($offer->isPublished());
    }

    public function test_admin_registers_mixup_with_canonical_url_mxn_and_new_condition(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('stores.create'))->assertOk()->assertSee('Mixup · VTEX');
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);$this->app->instance(StoreClient::class,$client);
        $data=['name'=>'Mixup','url'=>'https://mixup.com','platform'=>'mixup','currency'=>'USD','default_condition'=>'used','interval_hours'=>48];
        $this->post(route('stores.store'),$data)->assertSessionHasNoErrors()->assertRedirect();
        $store=Store::where('platform','mixup')->firstOrFail();
        $this->assertSame(MixupCatalog::URL,$store->url);$this->assertSame('MXN',$store->currency);$this->assertSame('new',$store->default_condition);
        $this->post(route('stores.store'),array_replace($data,['url'=>'https://mixup.com.other.example']))->assertSessionHasErrors('url');
    }

    public function test_missing_stock_verification_uses_the_matching_sku(): void
    {
        $store=$this->store();$this->client([],[$this->product(1,'Album - (Vinil) - Artist','vinyl',false)]);
        $offer=Offer::create(['store_id'=>$store->id,'external_id'=>'101','title'=>'Old','format'=>'vinyl','currency'=>'MXN','url'=>MixupCatalog::URL.'/album-1/p']);
        $this->assertSame('out_of_stock',app(StockAvailabilityVerifier::class)->verify($offer));
    }
}
