<?php

namespace Tests\Feature;

use App\Models\{Album, Offer, ScrapeRun, Store};
use App\Services\{CatalogImporter, ProductNormalizer, RevanchaIdentity, StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RevanchaIdentityTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $title, string $vendor, array $variants): array
    {
        return ['title'=>$title, 'vendor'=>$vendor, 'product_type'=>'jazz', 'handle'=>'album', 'variants'=>$variants];
    }

    private function variant(int $id, string $title = 'Default Title', bool $available = true): array
    {
        return ['id'=>$id, 'title'=>$title, 'price'=>'1100.50', 'available'=>$available, 'inventory_management'=>null, 'inventory_quantity'=>null];
    }

    private function import(Store $store, array $products, string $expectedStatus = 'success'): void
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->andReturn(['products'=>$products]);
        $this->app->instance(StoreClient::class, $client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame($expectedStatus, $run->fresh()->status, $run->fresh()->message ?? '');
    }

    private function store(string $url = 'https://revanchadf.com'): Store
    {
        return Store::create(['name'=>'Revancha', 'url'=>$url, 'platform'=>'shopify', 'currency'=>'MXN', 'logo_checked_at'=>now()]);
    }

    public function test_artist_and_complete_album_come_from_shopify_fields_without_variant_suffix(): void
    {
        $store=$this->store();
        $this->import($store, [
            $this->product('Oscuras Flores', 'Mansur', [$this->variant(1)]),
            $this->product('Spiritual Jazz 19 - West Coast USA Part 2', 'V/A', [$this->variant(2), $this->variant(3, 'Red Vinyl')]),
            $this->product('Cumbión Planetario', 'Rizomagic', [$this->variant(4)]),
        ]);
        $offers=$store->offers()->with('album')->get()->keyBy('external_id');
        $this->assertCount(4, $offers);
        $this->assertSame('Mansur', $offers[1]->album->artist);
        $this->assertSame('Oscuras Flores', $offers[1]->album->title);
        $this->assertSame('unknown', $offers[1]->format);
        $this->assertSame('V/A', $offers[2]->album->artist);
        $this->assertSame('Spiritual Jazz 19 - West Coast USA Part 2', $offers[2]->album->title);
        $this->assertSame($offers[2]->album_id, $offers[3]->album_id);
        $this->assertSame('vinyl', $offers[3]->format);
        $this->assertSame('Cumbión Planetario', $offers[4]->album->title);
        $this->assertSame('MXN', $offers[1]->currency);
        $this->assertEquals(1100.50, $offers[1]->price);
        $this->assertNull($offers[1]->source_metadata['reported_stock_quantity']);
    }

    public function test_reimport_repairs_automatic_identity_and_preserves_manual_identity_and_stock(): void
    {
        $store=$this->store();
        $wrong=Album::create(['match_key'=>str_repeat('a',64), 'artist'=>'Spiritual Jazz 19', 'title'=>'West Coast USA Part 2']);
        $manual=Album::create(['match_key'=>str_repeat('b',64), 'artist'=>'Manual artist', 'title'=>'Manual album']);
        foreach ([1=>false, 2=>true] as $id=>$reviewed) {
            Offer::create(['store_id'=>$store->id, 'external_id'=>(string)$id, 'album_id'=>$reviewed?$manual->id:$wrong->id, 'title'=>'Old title', 'reviewed'=>$reviewed, 'format'=>'cd', 'condition'=>'new', 'price'=>900, 'currency'=>'MXN', 'availability'=>'in_stock', 'url'=>$store->url.'/products/album']);
        }
        $this->import($store, [$this->product('Spiritual Jazz 19 - West Coast USA Part 2', 'V/A', [$this->variant(1), $this->variant(2, 'Default Title', false)])]);
        $auto=$store->offers()->where('external_id','1')->firstOrFail();
        $reviewed=$store->offers()->where('external_id','2')->firstOrFail();
        $this->assertSame('V/A', $auto->album->artist);
        $this->assertSame('Spiritual Jazz 19 - West Coast USA Part 2', $auto->album->title);
        $this->assertSame($manual->id, $reviewed->album_id);
        $this->assertTrue($reviewed->reviewed);
        $this->assertSame('cd', $reviewed->format);
        $this->assertSame('out_of_stock', $reviewed->availability);
        $this->assertEquals(1100.50, $reviewed->price);
    }

    public function test_missing_artist_stays_pending_even_with_dash_and_configured_format(): void
    {
        $store=$this->store();
        $store->update(['default_format'=>'vinyl']);
        $this->import($store, [$this->product('Album - Part Two', '', [$this->variant(1)])], 'warning');
        $offer=$store->offers()->firstOrFail();
        $this->assertNull($offer->album_id);
        $this->assertTrue($offer->source_metadata['identity_pending']);
        $this->assertSame('vinyl', $offer->format);
    }

    public function test_other_shopify_stores_keep_their_existing_identity_rule(): void
    {
        $store=$this->store('https://other.example');
        $this->import($store, [$this->product('Artist - Album', 'Record Label', [$this->variant(1)])]);
        $offer=$store->offers()->firstOrFail();
        $this->assertSame('Artist', $offer->album->artist);
        $this->assertSame('Album', $offer->album->title);
        $this->assertArrayNotHasKey('identity_evidence', $offer->source_metadata);
        $this->assertTrue(RevanchaIdentity::handles('https://www.revanchadf.com/collections/all'));
        $this->assertFalse(RevanchaIdentity::handles('https://revanchadf.com.other.example'));
    }

    public function test_fields_are_decoded_and_store_name_is_not_an_artist(): void
    {
        $resolver=app(RevanchaIdentity::class);
        $source=$resolver->enrich('Ignored variant', ['vendor'=>'  Artista &amp; Otro  ', 'product_title'=>'Álbum &amp; Parte - Dos']);
        $parsed=app(ProductNormalizer::class)->parse('Ignored variant', '', 'unknown', $source);
        $this->assertSame('Artista & Otro', $parsed['artist']);
        $this->assertSame('Álbum & Parte - Dos', $parsed['album']);
        $this->assertTrue($resolver->enrich('Album - Part', ['vendor'=>'Revancha DF'])['identity_pending']);
    }
}
