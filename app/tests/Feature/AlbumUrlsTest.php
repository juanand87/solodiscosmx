<?php
namespace Tests\Feature;

use App\Models\{Album,Offer,Store};
use App\Services\{AlbumUrl,PriceHistory,ProductNormalizer};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache,DB};
use Tests\TestCase;

class AlbumUrlsTest extends TestCase {
    use RefreshDatabase;

    private function offer(): Offer {
        $store=Store::create(['name'=>'Shop','url'=>'https://shop.example','platform'=>'shopify','active'=>true]);
        $album=Album::firstOrCreate(['match_key'=>app(ProductNormalizer::class)->key('Soda Stereo','Sueño Stereo')],['artist'=>'Soda Stereo','title'=>'Sueño Stereo']);
        return Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>'disc','title'=>'Sueño Stereo 2LP','format'=>'vinyl','condition'=>'new','currency'=>'MXN','price'=>35900,'availability'=>'in_stock','checked_at'=>now(),'url'=>'https://shop.example/disc','image'=>'https://shop.example/cover.jpg']);
    }
    public function test_numeric_and_alternative_format_urls_redirect_permanently_to_one_descriptive_url(): void {
        config(['app.url'=>'http://localhost']);$offer=$this->offer();$path='/album/soda-stereo-sueno-stereo/vinilo';
        foreach(['/album/'.$offer->album_id.'/vinyl','/album/'.$offer->album_id.'/vinilo','/album/'.$offer->album_id,'/album/soda-stereo-sueno-stereo/vinyl','/album/soda-stereo-sueno-stereo'] as $old){
            $this->get($old.'?return_to=%2F&utm_source=test')->assertStatus(301)->assertRedirect('http://localhost'.$path.'?return_to=%2F&utm_source=test');
        }
        $this->get($path)->assertOk()->assertSee('Sueño Stereo')->assertSee('Ver tienda');
        $this->get($path.'?return_to=%2F')->assertSee('<link rel="canonical" href="http://localhost'.$path.'">',false);
        $this->get('/album/'.$offer->album_id.'/cd')->assertNotFound();
        $this->get('/album/no-existe/vinilo')->assertNotFound();
        $this->get('/')->assertOk()->assertSee($path)->assertDontSee('/album/'.$offer->album_id.'/vinyl');
        $this->get('/sitemap-discos-1.xml')->assertOk()->assertSee('http://localhost'.$path)->assertDontSee('return_to');
    }
    public function test_slugs_are_unique_stable_and_shared_by_stores_and_formats(): void {
        $offer=$this->offer();$album=$offer->album;$original=$album->slug;
        $duplicate=$offer->replicate();$duplicate->external_id='cd';$duplicate->format='cd';$duplicate->save();
        $this->get('/album/'.$original.'/cd')->assertOk();
        $this->assertDatabaseCount('albums',1);
        $album->update(['title'=>'Sueño Stereo corregido']);$this->assertSame($original,$album->fresh()->slug);
        $second=Album::create(['artist'=>'Soda Stereo','title'=>'Sueno Stereo','match_key'=>'different-record']);
        $third=Album::create(['artist'=>'Soda Stereo','title'=>'Sueño Stereo!','match_key'=>'third-record']);
        $this->assertSame('soda-stereo-sueno-stereo-2',$second->slug);
        $this->assertSame('soda-stereo-sueno-stereo-3',$third->slug);
        $numeric=Album::create(['artist'=>null,'title'=>'123','match_key'=>'numeric']);$this->assertSame('disco-123',$numeric->slug);
        $this->assertSame('/album/'.$original.'/vinilo',parse_url(AlbumUrl::route([$album,'vinyl']),PHP_URL_PATH));
    }
    public function test_sold_out_stale_and_missing_pages_keep_their_url_without_obsolete_prices_or_buy_links(): void {
        $offer=$this->offer();$url=AlbumUrl::route([$offer->album,'vinyl']);
        foreach([
            ['availability'=>'out_of_stock','missing_since'=>null,'checked_at'=>now()],
            ['availability'=>'in_stock','missing_since'=>null,'checked_at'=>now()->subDays(9)],
            ['availability'=>'in_stock','missing_since'=>now(),'checked_at'=>now()],
        ] as $state){
            $offer->update($state);PriceHistory::invalidate();
            $response=$this->get($url)->assertOk()->assertSee('Sin ofertas disponibles')->assertSee('Sueño Stereo')->assertSee('https://shop.example/cover.jpg')->assertDontSee('Ver tienda');
            // Expired offers may show a clearly labelled historical price, never a current purchase offer.
            if($state['availability']==='in_stock' && !$state['missing_since'])$response->assertSee('Último precio')->assertSee('Precios anteriores, solo como referencia.');
            else $response->assertDontSee('35,900.00');
            $response->assertSee('index, follow, max-image-preview:large');
            $this->get('/album/'.$offer->album_id.'/vinyl')->assertStatus(301)->assertRedirect($url);
            $this->get('/sitemap-discos-1.xml')->assertOk()->assertSee('/album/soda-stereo-sueno-stereo/vinilo');
        }
        $offer->update(['availability'=>'in_stock','missing_since'=>null,'checked_at'=>now()]);
        $this->get($url)->assertOk()->assertSee('35,900.00')->assertSee('Ver tienda')->assertDontSee('Sin ofertas disponibles');
        $this->get($url.'?condition=used')->assertOk()->assertSee('Sin ofertas disponibles')->assertSee('noindex, follow')->assertSee('Ver ficha sin filtros');
    }
    public function test_excluded_inactive_and_plan_hidden_offers_do_not_create_public_fallback_pages(): void {
        $offer=$this->offer();$url=AlbumUrl::route([$offer->album,'vinyl']);
        $offer->update(['excluded_reason'=>'Not a record']);$this->get($url)->assertNotFound();
        $offer->update(['excluded_reason'=>null]);$offer->store->update(['active'=>false]);$this->get($url)->assertNotFound();
        $offer->store->update(['active'=>true,'portal_limited'=>true,'catalog_visibility_percent'=>0]);
        $this->get($url)->assertNotFound();$offer->update(['availability'=>'out_of_stock']);$this->get($url)->assertNotFound();
        Cache::flush();$this->get('/sitemap-discos-1.xml')->assertNotFound();
    }
    public function test_migration_backfills_existing_albums_in_id_order_without_changing_their_ids_or_offers(): void {
        $offer=$this->offer();$id=$offer->album_id;
        $migration=require database_path('migrations/2026_11_29_000000_add_album_slugs.php');$migration->down();
        DB::table('albums')->insert(['artist'=>'Soda Stereo','title'=>'Sueno Stereo','match_key'=>'legacy-collision']);
        $migration->up();
        $this->assertSame('soda-stereo-sueno-stereo',Album::findOrFail($id)->slug);
        $this->assertSame('soda-stereo-sueno-stereo-2',Album::where('match_key','legacy-collision')->firstOrFail()->slug);
        $this->assertSame($id,$offer->fresh()->album_id);
        $migration->up();$this->assertSame('soda-stereo-sueno-stereo',Album::findOrFail($id)->slug);
        $this->get('/album/'.$id.'/vinyl')->assertStatus(301);
    }
}
