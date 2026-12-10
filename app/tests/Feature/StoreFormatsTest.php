<?php

namespace Tests\Feature;

use App\Models\{Store, Offer, User, ScrapeRun};
use App\Services\{StoreConditions, StoreClient, CatalogImporter, ProductClassifier};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreFormatsTest extends TestCase
{
    use RefreshDatabase;

    private function store(): Store
    {
        return Store::create(['name'=>'Tienda', 'url'=>'https://example.com', 'platform'=>'shopify', 'currency'=>'CLP', 'default_condition'=>'unknown', 'logo_checked_at'=>now()]);
    }

    private function offer(Store $store, array $extra = []): Offer
    {
        return Offer::create($extra + ['store_id'=>$store->id, 'external_id'=>uniqid(), 'title'=>'Artist - Album', 'format'=>'unknown', 'condition'=>'new', 'price'=>12000, 'currency'=>'CLP', 'availability'=>'in_stock', 'checked_at'=>now(), 'url'=>'https://example.com/product']);
    }

    public function test_saving_fallback_updates_unknown_offers_but_preserves_known_manual_and_excluded_products(): void
    {
        $store = $this->store();
        $unknown = $this->offer($store);
        $known = $this->offer($store, ['title'=>'Artist - Album CD', 'format'=>'cd']);
        $manual = $this->offer($store, ['reviewed'=>true]);
        $excluded = $this->offer($store, ['excluded_reason'=>'Accesorio']);
        $ambiguous = $this->offer($store, ['title'=>'Artist - Album (LP+CD)']);
        $before = $unknown->getAttributes();

        app(StoreConditions::class)->configure($store, ['default_format'=>'vinyl']);
        $this->assertSame('vinyl', $unknown->fresh()->format);
        $this->assertSame(ProductClassifier::STORE_FORMAT_EVIDENCE, $unknown->fresh()->format_evidence);
        $this->assertSame('cd', $known->fresh()->format);
        foreach ([$manual, $excluded, $ambiguous] as $offer) { $this->assertSame('unknown', $offer->fresh()->format); }
        foreach (['price','currency','availability','checked_at','condition','title','album_id'] as $field) {
            $this->assertSame($before[$field]??null, $unknown->fresh()->getAttributes()[$field]??null);
        }
        $this->assertDatabaseCount('offer_observations', 0);
        $this->assertDatabaseCount('offer_events', 0);

        app(StoreConditions::class)->configure($store, ['default_format'=>'cd']);
        $this->assertSame('cd', $unknown->fresh()->format);
        app(StoreConditions::class)->configure($store, ['default_format'=>'unknown']);
        $this->assertSame('unknown', $unknown->fresh()->format);
        $this->assertSame('cd', $known->fresh()->format);
    }

    public function test_form_saves_valid_fallback_and_rejects_invalid_format(): void
    {
        $store = $this->store();
        $this->actingAs(User::factory()->create());
        $this->get(route('stores.create'))->assertOk()->assertSee('Formato de respaldo');
        $this->get(route('stores.edit', $store))->assertOk()->assertSee('CD cuando no se pueda detectar')->assertSee('Vinilo cuando no se pueda detectar');
        $client = \Mockery::mock(StoreClient::class);
        $client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);
        $this->app->instance(StoreClient::class, $client);
        $data = ['name'=>$store->name, 'url'=>$store->url, 'platform'=>'shopify', 'currency'=>'CLP', 'default_condition'=>'unknown', 'default_format'=>'cd', 'interval_hours'=>48, 'active'=>1];
        $this->put(route('stores.update', $store), $data)->assertRedirect(route('admin'))->assertSessionHasNoErrors();
        $this->assertSame('cd', $store->fresh()->default_format);
        $this->put(route('stores.update', $store), array_replace($data, ['default_format'=>'dvd']))->assertSessionHasErrors('default_format');
        $this->assertSame('cd', $store->fresh()->default_format);
    }

    public function test_import_uses_current_fallback_even_with_stale_job_and_detected_format_still_wins(): void
    {
        $store = $this->store();
        $stale = $store->fresh();
        $store->update(['default_format'=>'vinyl']);
        $client = \Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturn(['products'=>[
            ['title'=>'Artist - Album', 'handle'=>'album', 'variants'=>[['id'=>10, 'title'=>'Default Title', 'price'=>'12000', 'available'=>true]]],
            ['title'=>'Artist - Another Album CD', 'handle'=>'another', 'variants'=>[['id'=>11, 'title'=>'Default Title', 'price'=>'12000', 'available'=>true]]],
        ]]);
        $this->app->instance(StoreClient::class, $client);
        $run = ScrapeRun::create(['store_id'=>$store->id]);
        $run->setRelation('store', $stale);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('success', $run->fresh()->status);
        $this->assertSame('vinyl', $store->offers()->where('external_id','10')->sole()->format);
        $this->assertSame('cd', $store->offers()->where('external_id','11')->sole()->format);
    }
}
