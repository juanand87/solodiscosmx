<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\{Album,Offer,Store};
use App\Services\{AlbumUrl,ProductSeo};
class SeoProductAndFreshnessTest extends TestCase {
    use RefreshDatabase;
    private function offer(array $extra=[],?Album $album=null,?Store $store=null):Offer {
        $store??=Store::create(['name'=>'Shop','url'=>'https://'.uniqid().'.example','platform'=>'woocommerce','active'=>true]);
        $album??=Album::create(['artist'=>'Queen','title'=>'Greatest Hits','match_key'=>uniqid()]);
        return Offer::create($extra+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>'Greatest Hits CD','format'=>'cd','condition'=>'new','price'=>10000,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/disc','image'=>$store->url.'/cover.jpg']);
    }
    private function graph($response):array {$dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());return json_decode((new \DOMXPath($dom))->evaluate('string(//script[@type="application/ld+json"])'),true,512,JSON_THROW_ON_ERROR)['@graph'];}
    public function test_single_public_offer_has_real_price_seller_and_validated_identifier_without_fake_reviews():void {
        $offer=$this->offer(['source_metadata'=>['barcode'=>'075596065412','sku'=>'INTERNAL-001']]);
        $graph=$this->graph($this->get(AlbumUrl::route([$offer->album,'cd']))->assertOk());$product=collect($graph)->firstWhere('@type','Product');
        $this->assertSame('00075596065412',$product['gtin14']);$this->assertSame(10000,$product['offers']['price']);$this->assertSame('MXN',$product['offers']['priceCurrency']);$this->assertSame($offer->url,$product['offers']['url']);$this->assertSame('Shop',$product['offers']['seller']['name']);
        $this->assertArrayNotHasKey('aggregateRating',$product);$this->assertArrayNotHasKey('sku',$product);$this->assertSame('Queen',$graph[0]['byArtist']['name']);
        $offer->update(['availability'=>'out_of_stock']);$this->assertNull(collect($this->graph($this->get(AlbumUrl::route([$offer->album,'cd']))->assertOk()))->firstWhere('@type','Product'));
    }
    public function test_aggregate_requires_a_shared_barcode_same_condition_and_deduplicates_stores():void {
        $first=$this->offer(['source_metadata'=>['barcode'=>'075596065412']]);
        $second=$this->offer(['price'=>15000,'source_metadata'=>['barcode'=>'0075596065412']],$first->album);
        $this->offer(['price'=>17000,'source_metadata'=>['barcode'=>'075596065412']],$first->album,$second->store);
        $graph=$this->graph($this->get(AlbumUrl::route([$first->album,'cd']))->assertOk());$product=collect($graph)->firstWhere('@type','Product');
        $this->assertSame('AggregateOffer',$product['offers']['@type']);$this->assertSame(2,$product['offers']['offerCount']);$this->assertSame(10000,$product['offers']['lowPrice']);$this->assertSame(15000,$product['offers']['highPrice']);
        $this->get(AlbumUrl::route([$first->album,'cd']))->assertOk()->assertSee('compara 2 tiendas')->assertSee('hasta $15,000.00')->assertDontSee('hasta $17,000.00');
        $second->update(['condition'=>'used']);$this->assertNull(collect($this->graph($this->get(AlbumUrl::route([$first->album,'cd']))->assertOk()))->firstWhere('@type','Product'));
        $second->update(['condition'=>'new','source_metadata'=>['sku'=>'075596065412']]);$this->assertNull(collect($this->graph($this->get(AlbumUrl::route([$first->album,'cd']))->assertOk()))->firstWhere('@type','Product'));
        $second->update(['source_metadata'=>['barcode'=>'4006381333931']]);$this->assertNull(collect($this->graph($this->get(AlbumUrl::route([$first->album,'cd']))->assertOk()))->firstWhere('@type','Product'));
    }
    public function test_missing_catalogue_pages_return_404_but_first_page_empty_search_remains_useful():void {
        $this->offer();$this->get('/?page=99999')->assertNotFound()->assertHeader('X-Robots-Tag','noindex, nofollow');
        $this->get('/?format=vinyl&page=2')->assertNotFound();$this->get('/descuentos?page=99999')->assertNotFound();$this->get('/?q=NoSuchAlbum')->assertOk();$this->get('/?page=-1')->assertSessionHasErrors('page');
    }
    public function test_sitemap_dates_change_for_public_content_but_not_for_a_repeated_stock_check():void {
        $this->travelTo(now()->startOfSecond());$offer=$this->offer();$first=$this->lastmod();$this->assertNotEmpty($first);
        $this->travel(2)->hours();$offer->update(['checked_at'=>now(),'stock_quantity_checked_at'=>now(),'stock_quantity'=>7]);$this->assertSame($first,$this->lastmod());
        $this->travel(1)->hours();$offer->update(['price'=>9000]);$price=$this->lastmod();$this->assertNotSame($first,$price);
        $this->travel(1)->hours();$offer->album->update(['title'=>'Greatest Hits Remastered']);$this->assertNotSame($price,$this->lastmod());
        $titleDate=$this->lastmod();$this->travel(1)->hours();app(\App\Services\StoreConditions::class)->configure($offer->store,['default_condition'=>'used']);$this->assertNotSame($titleDate,$this->lastmod());
        $this->travelBack();
    }
    private function lastmod():string {return (string)simplexml_load_string($this->get('/sitemap-discos-1.xml')->assertOk()->getContent())->url[0]->lastmod;}
}
