<?php

namespace Tests\Feature;

use App\Models\{Store, Offer, User, ScrapeRun};
use App\Services\{StoreFormats, StoreConditions, StoreClient, CatalogImporter, ProductClassifier};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryFormatsTest extends TestCase
{
    use RefreshDatabase;

    private function store(): Store
    {
        return Store::create(['name'=>'Tienda', 'url'=>'https://example.com', 'platform'=>'woocommerce', 'currency'=>'CLP', 'default_condition'=>'unknown', 'default_format'=>'category', 'cd_format_categories'=>'Audioteca compacta', 'vinyl_format_categories'=>'Edición analógica', 'category_format_fallback'=>'unknown', 'active'=>true, 'logo_checked_at'=>now()]);
    }

    private function parse(Store $store, array $source, string $title='Artist - Album'): array
    {
        return app(StoreFormats::class)->parse($store,$title,'',$source);
    }

    public function test_category_names_slugs_and_collection_are_matched_without_using_tags(): void
    {
        $store=$this->store();
        $this->assertSame('cd',$this->parse($store,['categories'=>[['name'=>'AUDIOTECA COMPACTA']]])['format']);
        $this->assertSame('vinyl',$this->parse($store,['category_slugs'=>['edicion-analogica']])['format']);
        $this->assertSame('vinyl',$this->parse($store,['collection'=>'Edición analógica'])['format']);
        $this->assertSame('unknown',$this->parse($store,['tags'=>['Audioteca compacta']])['format']);
        $this->assertSame('unknown',$this->parse($store,['categories'=>['Otra edición analógica especial']])['format']);
        $store->update(['category_format_fallback'=>'cd']);
        $this->assertSame('cd',$this->parse($store,['categories'=>['Otros']])['format']);
        $this->assertSame('cd',$this->parse($store,[])['format']);
        $this->assertSame('cd',$this->parse($store,['tags'=>['Otros']])['format']);
        $conflict=$this->parse($store,['categories'=>['Audioteca compacta','Edición analógica']]);
        $this->assertSame('unknown',$conflict['format']);
        $this->assertSame(ProductClassifier::CATEGORY_CONFLICT_EVIDENCE,$conflict['format_evidence']);
    }

    public function test_explicit_formats_and_exclusions_are_preserved(): void
    {
        $store=$this->store();$categories=['categories'=>['Edición analógica']];
        $this->assertSame('cd',$this->parse($store,$categories,'Artist - Album CD')['format']);
        $this->assertSame('cd',$this->parse($store,$categories+['variant_title'=>'CD'])['format']);
        $this->assertSame('cd',$this->parse($store,$categories+['product_type'=>'CD'])['format']);
        $this->assertSame('cd',$this->parse($store,$categories+['tags'=>['CD']])['format']);
        $this->assertSame('cd',$this->parse($store,$categories+['reference_format'=>'cd'])['format']);
        $this->assertSame('cd',app(StoreFormats::class)->parse($store,'Artist - Album','CD')['format']);
        $this->assertSame('cd',$this->parse($store,$categories+['attributes'=>['Formato: CD']])['format']);
        $this->assertSame('cd',app(StoreFormats::class)->parse($store,'Artist - Album','',$categories,'Formato: CD')['format']);
        $this->assertSame('cd',$this->parse($store,['categories'=>['Audioteca compacta','Edición analógica']],'Artist - Album CD')['format']);
        $this->assertSame('unknown',$this->parse($store,$categories,'Artist - Album (LP+CD)')['format']);
        $excluded=$this->parse($store,$categories+['product_type'=>'Tornamesa']);
        $this->assertNotNull($excluded['excluded_reason']);$this->assertSame('unknown',$excluded['format']);
    }

    public function test_detection_then_categories_then_fallback_even_when_categories_are_absent(): void
    {
        $store=$this->store();$store->update(['category_format_fallback'=>'cd']);
        $detected=$this->parse($store,['categories'=>['Edición analógica'],'tags'=>['CD']]);
        $this->assertSame('cd',$detected['format']);
        $this->assertNotSame(ProductClassifier::CATEGORY_FORMAT_EVIDENCE,$detected['format_evidence']);
        $category=$this->parse($store,['categories'=>['Edición analógica']]);
        $this->assertSame('vinyl',$category['format']);
        $this->assertSame(ProductClassifier::CATEGORY_FORMAT_EVIDENCE,$category['format_evidence']);
        foreach([[],['categories'=>[]],['categories'=>['Sin coincidencia']]] as $source){
            $parsed=$this->parse($store,$source);
            $this->assertSame('cd',$parsed['format']);
            $this->assertSame(ProductClassifier::CATEGORY_FALLBACK_EVIDENCE,$parsed['format_evidence']);
        }
        $store->update(['category_format_fallback'=>'vinyl']);
        $this->assertSame('vinyl',$this->parse($store,[])['format']);
        $this->assertSame('unknown',$this->parse($store,['tags'=>['CD','Vinilo']])['format']);
        $this->assertSame('unknown',$this->parse($store,['categories'=>['Audioteca compacta','Edición analógica']])['format']);
        $store->update(['category_format_fallback'=>'unknown']);
        $this->assertSame('unknown',$this->parse($store,[])['format']);
    }

    public function test_saving_existing_settings_applies_the_fallback_without_categories_but_keeps_manual_corrections(): void
    {
        $store=$this->store();$store->update(['category_format_fallback'=>'vinyl']);
        $data=['store_id'=>$store->id,'title'=>'Artist - Album','format'=>'unknown','condition'=>'new','price'=>800,'currency'=>'CLP','availability'=>'in_stock','url'=>$store->url.'/product','checked_at'=>now()];
        $offer=Offer::create($data+['external_id'=>'1']);
        $manual=Offer::create(['external_id'=>'2','reviewed'=>true]+$data);
        app(StoreConditions::class)->configure($store,[]);
        $this->assertSame('vinyl',$offer->fresh()->format);
        $this->assertSame(ProductClassifier::CATEGORY_FALLBACK_EVIDENCE,$offer->fresh()->format_evidence);
        $this->assertSame('unknown',$manual->fresh()->format);
        $this->assertDatabaseCount('offer_events',0);
        $this->assertDatabaseCount('offer_observations',0);
    }

    public function test_rule_changes_reclassify_existing_offers_without_changing_condition_price_stock_or_manual_corrections(): void
    {
        $store=$this->store();$store->update(['default_format'=>'unknown']);
        $data=['store_id'=>$store->id,'title'=>'Artist - Album','format'=>'unknown','condition'=>'used','price'=>800,'currency'=>'CLP','availability'=>'in_stock','url'=>$store->url.'/product','source_metadata'=>['categories'=>['Edición analógica']],'checked_at'=>now()];
        $offer=Offer::create($data+['external_id'=>'1']);
        $manual=Offer::create(['external_id'=>'2','reviewed'=>true]+$data);
        $before=$offer->getAttributes();
        app(StoreConditions::class)->configure($store,['default_format'=>'category']);
        $this->assertSame('vinyl',$offer->fresh()->format);
        $this->assertSame('unknown',$manual->fresh()->format);
        foreach(['price','condition','availability','checked_at','album_id'] as $field)$this->assertSame($before[$field]??null,$offer->fresh()->getAttributes()[$field]??null);
        $this->assertDatabaseCount('offer_events',0);$this->assertDatabaseCount('offer_observations',0);
        app(StoreConditions::class)->configure($store,['cd_format_categories'=>'Edición analógica','vinyl_format_categories'=>'Otra']);
        $this->assertSame('cd',$offer->fresh()->format);
        app(StoreConditions::class)->configure($store,['default_format'=>'unknown']);
        $this->assertSame('unknown',$offer->fresh()->format);
    }

    public function test_form_saves_rules_and_rejects_missing_or_overlapping_lists(): void
    {
        $store=$this->store();$this->actingAs(User::factory()->create());
        $this->get(route('stores.edit',$store))->assertOk()->assertSee('Categorías de CDs')->assertSee('Categorías de vinilos')->assertSee('Identificar formato por categoría');
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);$this->app->instance(StoreClient::class,$client);
        $data=['name'=>$store->name,'url'=>$store->url,'platform'=>'woocommerce','currency'=>'CLP','default_condition'=>'unknown','default_format'=>'category','cd_format_categories'=>'Audioteca compacta','vinyl_format_categories'=>'Edición analógica','category_format_fallback'=>'cd','interval_hours'=>48,'active'=>1];
        $this->put(route('stores.update',$store),$data)->assertRedirect(route('admin'))->assertSessionHasNoErrors();
        $this->assertSame('cd',$store->fresh()->category_format_fallback);
        $this->assertSame('Edición analógica',$store->fresh()->vinyl_format_categories);
        $this->put(route('stores.update',$store),array_replace($data,['cd_format_categories'=>'EDICION-ANALOGICA']))->assertSessionHasErrors('vinyl_format_categories');
        $this->put(route('stores.update',$store),array_replace($data,['cd_format_categories'=>'','vinyl_format_categories'=>'']))->assertSessionHasErrors('cd_format_categories');
        $this->put(route('stores.update',$store),array_replace($data,['category_format_fallback'=>'dvd']))->assertSessionHasErrors('category_format_fallback');
    }

    public function test_woocommerce_import_uses_current_category_rules_instead_of_stale_job_settings(): void
    {
        $store=$this->store();$stale=$store->fresh();$store->update(['cd_format_categories'=>'Compacta','vinyl_format_categories'=>'Analógica']);
        $product=['id'=>1,'name'=>'Artist - Album','type'=>'simple','prices'=>['price'=>'80000','currency_minor_unit'=>2,'currency_code'=>'MXN'],'categories'=>[['name'=>'Analógica','slug'=>'analogica']],'is_in_stock'=>true,'permalink'=>'https://example.com/product'];
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn([$product]);$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);$run->setRelation('store',$stale);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);
        $this->assertSame('vinyl',$store->offers()->sole()->format);
        $this->assertSame('MXN',$store->offers()->sole()->currency);
    }

    public function test_shopify_retains_the_collection_actually_queried_for_category_rules(): void
    {
        config(['scraping.shopify_collections'=>['example.com'=>['analogica']]]);
        $store=$this->store();$store->update(['platform'=>'shopify','vinyl_format_categories'=>'Analógica']);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->with($store->url,'/collections/analogica/products.json',['limit'=>100,'page'=>1])->andReturn(['products'=>[
            ['id'=>1,'title'=>'Artist - Album','handle'=>'album','variants'=>[['id'=>10,'title'=>'Default Title','price'=>'800','available'=>true]]]
        ]]);$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);
        $offer=$store->offers()->sole();$this->assertSame('vinyl',$offer->format);$this->assertSame('analogica',$offer->source_metadata['collection']);
    }
}
