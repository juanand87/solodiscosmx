<?php

namespace Tests\Feature;

use App\Models\{Album,Offer,ScrapeRun,Store};
use App\Services\{CatalogImporter,MixupCatalog,StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MixupImportPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $brand='MIXUP'): array
    {
        return ['productId'=>'1','productName'=>'Thriller - (Cd) - Michael Jackson','brand'=>$brand,'link'=>'/thriller/p','categories'=>['/Cd/'],
            'items'=>[['itemId'=>'101','sellers'=>[['sellerId'=>'1','commertialOffer'=>['Price'=>380,'AvailableQuantity'=>100]]]]]];
    }

    private function store(string $platform='mixup'): Store
    {
        return Store::create(['name'=>'Mixup','platform'=>$platform,'url'=>$platform==='mixup'?MixupCatalog::URL:'https://other.example','currency'=>'MXN','logo_checked_at'=>now()]);
    }

    private function offer(Store $store,array $source=[],bool $reviewed=false): Offer
    {
        $album=Album::firstOrCreate(['match_key'=>str_repeat('a',64)],['artist'=>'Michael Jackson','title'=>'Thriller']);
        return Offer::create(['store_id'=>$store->id,'external_id'=>'101','title'=>'Thriller - (Cd) - Michael Jackson','album_id'=>$album->id,'format'=>'cd','condition'=>'new',
            'price'=>380,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'reviewed'=>$reviewed,'source_metadata'=>$source,'url'=>$store->url.'/thriller/p']);
    }

    public function test_imported_brand_categories_and_origin_override_a_national_label(): void
    {
        $connector=app(MixupCatalog::class);
        foreach(['brand','categories','Origen','properties'] as $field){
            $p=$this->product();
            if($field==='brand')$p['brand']='Importado';
            if($field==='categories')$p['categories'][]='/Cd/Importados/';
            if($field==='Origen')$p['Origen']=['Importación'];
            if($field==='properties')$p['properties']=[['originalName'=>'Origen','values'=>['Importado']]];
            $source=$connector->product($p,'cd')[0]['source'];
            $this->assertSame(MixupCatalog::IMPORTED_REASON,$source['catalog_exclusion']);
            $this->assertTrue(MixupCatalog::isImported($source));
        }
        $p=$this->product('Another Label');$p['Origen']=['USA'];
        $source=$connector->product($p,'cd')[0]['source'];
        $this->assertArrayNotHasKey('catalog_exclusion',$source);
        $this->assertSame('Michael Jackson',$source['artist']);
        $this->assertSame('Another Label',$source['brand']);
    }

    public function test_brand_discovery_excludes_imported_without_requiring_mexican_manufacture(): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($base,$path,$q){
            $this->assertStringNotContainsString('/brand/importado',$path);
            if(str_contains($path,'/facets/'))return ['facets'=>[['key'=>'brand','values'=>[
                ['name'=>'Importado','value'=>'importado'],['name'=>'Another Label','value'=>'another-label'],
            ]]]];
            $this->assertStringContainsString('/brand/another-label',$path);
            return ['recordsFiltered'=>1,'products'=>[$this->product('Another Label')],'pagination'=>['perPage'=>$q['count'],'current'=>['index'=>1]]];
        });
        $batch=(new MixupCatalog($client))->page(MixupCatalog::URL,0,1);
        $this->assertSame(1,$batch['total']);$this->assertFalse($batch['has_next']);
        $this->assertArrayNotHasKey('catalog_exclusion',$batch['products'][0]['source']);
    }

    public function test_migration_unpublishes_imports_and_unverified_legacy_offers_without_events_or_identity_changes(): void
    {
        $imported=$this->offer($this->store(),['categories'=>['/Cd/Importados/']],true);
        $pending=$this->offer($this->store());
        $verified=$this->offer($this->store(),['brand'=>'Other Label','mixup_policy_version'=>MixupCatalog::POLICY_VERSION]);
        $other=$this->offer($this->store('shopify'),['brand'=>'Importado']);
        $before=$imported->only(['album_id','format','condition','price','availability','checked_at','reviewed']);
        $migration=require database_path('migrations/2026_12_11_020000_exclude_mixup_imports.php');
        $migration->up();$migration->up();
        $this->assertSame(MixupCatalog::IMPORTED_REASON,$imported->fresh()->excluded_reason);
        $this->assertSame(MixupCatalog::PENDING_ORIGIN_REASON,$pending->fresh()->excluded_reason);
        $this->assertEquals($before,$imported->fresh()->only(array_keys($before)));
        $this->assertFalse($imported->fresh()->isPublished());$this->assertFalse($pending->fresh()->isPublished());
        $this->assertTrue($verified->fresh()->isPublished());$this->assertTrue($other->fresh()->isPublished());
        $this->assertDatabaseCount('offer_events',0);$this->assertDatabaseCount('offer_observations',0);
    }

    public function test_imported_manual_offer_stays_unpublished_and_confirmed_nonimported_offer_returns(): void
    {
        $store=$this->store();$old=$this->offer($store,[],true);
        $old->update(['excluded_reason'=>MixupCatalog::PENDING_ORIGIN_REASON]);
        $product=$this->product('Importado');
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($b,$path,$q)use(&$product){
            if(str_contains($path,'/facets/'))return ['facets'=>[['key'=>'brand','values'=>[['name'=>'MIXUP','value'=>'mixup']]]]];
            $cd=str_contains($path,'/category-1/cd');
            return ['recordsFiltered'=>$cd?1:0,'products'=>$cd?[$product]:[],'pagination'=>['perPage'=>$q['count'],'current'=>['index'=>1]]];
        });$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        for($i=0;$i<2;$i++)app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('success',$run->fresh()->status,$run->fresh()->message);
        $this->assertSame(MixupCatalog::IMPORTED_REASON,$old->fresh()->excluded_reason);
        $this->assertFalse($old->fresh()->isPublished());$this->assertTrue($old->fresh()->reviewed);
        $album=$old->album_id;
        $product=$this->product('Other Label');
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        for($i=0;$i<2;$i++)app(CatalogImporter::class)->run($run->fresh());
        $this->assertNull($old->fresh()->excluded_reason);$this->assertSame($album,$old->fresh()->album_id);
        $this->assertTrue($old->fresh()->isPublished());
        $this->assertSame('cd',$old->fresh()->format);
        $this->assertSame('new',$old->fresh()->condition);
    }

    public function test_new_imported_products_are_not_inserted_and_old_cursor_restarts_with_new_policy(): void
    {
        $store=$this->store();$store->update(['next_page'=>12]);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturnUsing(function($b,$p,$q){
            if(str_contains($p,'/facets/'))return ['facets'=>[['key'=>'brand','values'=>[['name'=>'MIXUP','value'=>'mixup']]]]];
            return ['recordsFiltered'=>1,'products'=>[$this->product('Importado')],'pagination'=>['perPage'=>$q['count'],'current'=>['index'=>1]]];
        });$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'continuation_state'=>['mixup_cursor'=>['total'=>999,'queue'=>[]],'mixup_ids'=>['101'=>true]]]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->fresh()->status,$run->fresh()->message);
        $this->assertSame(MixupCatalog::POLICY_VERSION,$run->fresh()->continuation_state['mixup_policy_version']);
        $this->assertSame(1,$run->fresh()->current_page);$this->assertDatabaseCount('offers',0);
    }
}
