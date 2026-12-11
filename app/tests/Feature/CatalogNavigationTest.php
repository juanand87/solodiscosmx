<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Album,Offer,Store};

class CatalogNavigationTest extends TestCase {
    use RefreshDatabase;
    private function catalogue(int $count=1): Offer {
        $store=Store::create(['name'=>'Shop','url'=>'https://shop.example','platform'=>'shopify','currency'=>'MXN','logo_url'=>'https://shop.example/logo.png']);
        for($i=1;$i<=$count;$i++){
            $album=Album::create(['match_key'=>hash('sha256','navigation-'.$i),'artist'=>'Artist','title'=>'Album '.$i]);
            $offer=Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>(string)$i,'title'=>'Artist - Album '.$i,'format'=>'cd','condition'=>'new','currency'=>'MXN','price'=>10000,'availability'=>'in_stock','checked_at'=>now(),'url'=>'https://shop.example/product/'.$i]);
        }
        return $offer;
    }
    public function test_in_feed_placement_and_short_pages(): void {
        $offer = $this->catalogue(39);
        $slot = 'data-ad-slot="6795967777"';
        $html = $this->get('/?q=Artist')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, $slot));
        $this->assertSame(10, substr_count(explode($slot, $html)[0], 'data-catalog-product'));
        $this->get('/?q=Artist&page=2')->assertOk()->assertDontSee($slot, false);
        $this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd']))->assertOk()
            ->assertSeeInOrder(['data-offer-price=', $slot, 'album-price-history'], false);
    }
    public function test_page_sizes_are_bounded_and_carried_through_pagination_and_album_links(): void {
        $this->catalogue(260);
        foreach([25,50,100,250] as $size){
            $response=$this->get(route('catalog',['q'=>'Artist','format'=>'cd','condition'=>'new','sort'=>'stores','per_page'=>$size]))->assertOk();
            $page=$response->viewData('publications');$this->assertCount($size,$page->items());$this->assertSame(260,$page->total());
            $this->assertStringContainsString('per_page='.$size,$page->url(2));
        }
        $this->assertCount(25,$this->get('/?q=Artist')->viewData('publications')->items());
        foreach([24,251,10000,'all'] as $size)$this->get('/?per_page='.$size)->assertRedirect()->assertSessionHasErrors('per_page');
        $return='/?q=Artist&format=cd&condition=new&sort=stores&per_page=50&page=2';
        $response=$this->get($return)->assertOk();$first=$response->viewData('publications')->first();
        $response->assertSee(\App\Services\AlbumUrl::route([$first->album_id,'cd','return_to'=>$return]));
        $this->assertCount(50,$response->viewData('publications')->items());
    }
    public function test_cd_catalogue_alternates_cdmania_and_widely_available_albums_without_breaking_pagination(): void {
        $this->catalogue(32);
        $offers=Offer::orderBy('id')->get();
        $cdmania=Store::create(['name'=>'CDManía','url'=>'https://www.cdmania.cl','platform'=>'prestashop','active'=>true]);
        foreach($offers->take(8) as $offer){
            $copy=$offer->replicate();$copy->store_id=$cdmania->id;$copy->save();
        }
        $popular=$offers->slice(10,8);
        for($i=0;$i<3;$i++){
            $store=Store::create(['name'=>'Extra '.$i,'url'=>'https://comparison'.$i.'.example','platform'=>'shopify','active'=>true]);
            foreach($popular as $offer){$copy=$offer->replicate();$copy->store_id=$store->id;$copy->save();}
        }
        // A sold-out CDManía listing cannot promote an otherwise available album.
        $soldOut=$offers->last()->replicate();$soldOut->store_id=$cdmania->id;$soldOut->availability='out_of_stock';$soldOut->save();
        $response=$this->get('/?format=cd')->assertOk();
        $page=$response->viewData('publications');$first=$page->pluck('album_id');
        $this->assertSame(32,$page->total());
        foreach(range(0,9) as $index){
            $expected=$index%2===0?$offers->take(8)->pluck('album_id'):$popular->pluck('album_id');
            $this->assertContains($first[$index],$expected);
        }
        $this->assertCount(25,$first->unique());
        $response->assertSessionHas('catalog.cdmania.picks',$first->take(10)->all());
        $second=$this->get('/?format=cd&page=2')->assertOk()->viewData('publications')->pluck('album_id');
        $this->assertCount(7,$second);$this->assertCount(0,$first->intersect($second));
        // Other explicit sorting still uses its normal ranking.
        $offers->last()->update(['updated_at'=>now()->addMinute()]);
        $recent=$this->get('/?format=cd&sort=recent')->assertOk()->viewData('publications')->first();
        $this->assertSame($offers->last()->album_id,$recent->album_id);
    }
    public function test_album_has_two_clear_return_links_and_preserves_origin_between_formats(): void {
        $offer=$this->catalogue();$vinyl=$offer->replicate();$vinyl->external_id='vinyl';$vinyl->format='vinyl';$vinyl->save();
        $return='/?q=Artist&format=cd&condition=new&sort=stores&per_page=100&page=3';
        $response=$this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd','return_to'=>$return]))->assertOk()->assertDontSee('Comprobado:')->assertDontSee('Sin envío')->assertSee('+ envío');
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xpath=new \DOMXPath($dom);
        $links=$xpath->query('//a[@data-catalog-return]');$this->assertSame(2,$links->length);
        foreach($links as $link)$this->assertSame($return,$link->getAttribute('href'));
        $response->assertSee(\App\Services\AlbumUrl::route([$offer->album_id,'vinyl','return_to'=>$return]));
    }
    public function test_return_links_only_accept_the_catalog_path(): void {
        $offer=$this->catalogue();
        foreach(['https://outside.example','//outside.example','/admin',"/?q=x\r\ny"] as $return){
            $response=$this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd','return_to'=>$return]))->assertOk();
            $this->assertSame(route('catalog').'#catalogo',$response->viewData('backUrl'));
        }
    }
    public function test_best_price_marks_all_visible_ties_and_respects_condition_filter(): void {
        $offer=$this->catalogue();
        foreach([['tie',10000,'new'],['higher',12000,'new'],['used',9000,'used']] as [$id,$price,$condition]){
            $copy=$offer->replicate();$copy->external_id=$id;$copy->price=$price;$copy->condition=$condition;$copy->save();
        }
        $check=function($response){
            $response->assertOk();$dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $xpath=new \DOMXPath($dom);return $xpath->query('//article[contains(concat(" ",normalize-space(@class)," ")," offer-best-price ")]');
        };
        $all=$check($this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd'])));$this->assertSame(1,$all->length);$this->assertStringContainsString('9,000.00',$all->item(0)->textContent);
        $new=$check($this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd','condition'=>'new'])));$this->assertSame(2,$new->length);
        foreach($new as $row){$this->assertStringContainsString('Mejor precio',$row->textContent);$this->assertStringContainsString('10,000.00',$row->textContent);}
    }
    public function test_guest_navigation_and_logo_controls_are_public_without_an_admin_button(): void {
        $this->catalogue();
        $this->get('/')->assertOk()->assertSee('Top 10 Tiendas')->assertSee('Ver tiendas anteriores')->assertSee('Pausar avance de tiendas')
            ->assertSee('Resultados por página')->assertSee('250 discos')->assertDontSee('href="'.route('login').'"',false)->assertSee('data-logo-carousel',false);
        $this->get('/login')->assertOk();
    }
    public function test_featured_shops_popular_first_disc_and_guest_rating():void {
        $offer=$this->catalogue(3);
        $offer->album->update(['artist'=>'Soda Stereo']);
        foreach(['CDManía','Viniloteca','A','B','C','D','E','F','G'] as $i=>$name){
            $store=Store::create(['name'=>$name,'url'=>"https://s$i.example",'platform'=>'shopify','active'=>true,'logo_url'=>"https://s$i.example/logo.png"]);
            if($i<2){$extra=$offer->replicate();$extra->store_id=$store->id;$extra->save();}
        }
        $page=$this->get('/?sort=featured')->assertOk()->assertSee('Destacados');
        $this->assertSame(1,$page->viewData('publications')->total());
        $this->assertSame($offer->album_id,$page->viewData('publications')->first()->album_id);
        $this->assertSame(3,$this->get('/?sort=stores')->assertOk()->viewData('publications')->total());
        $shops=$page->viewData('partnerStores');
        $this->assertCount(7,$shops);
        $this->assertEqualsCanonicalizing(['CDManía','Viniloteca'],$shops->where('featured_link',true)->pluck('name')->all());
        $url=route('albums.rate',$offer->album_id);
        $response=$this->post($url,['stars'=>3])->assertRedirect();
        $this->withCookie('album_voter',$response->getCookie('album_voter')->getValue())->post($url,['stars'=>5])->assertRedirect();
        $this->assertDatabaseCount('album_ratings',1);
        $this->assertDatabaseHas('album_ratings',['album_id'=>$offer->album_id,'stars'=>5]);
    }
    public function test_home_features_real_published_discs_without_duplicate_album_formats_or_invented_discounts(): void {
        $offer=$this->catalogue();$offer->update(['image'=>'https://shop.example/cover.jpg']);
        $other=Store::create(['name'=>'Other','url'=>'https://other.example','platform'=>'shopify','active'=>true]);
        $copy=$offer->replicate();$copy->store_id=$other->id;$copy->save();
        $this->assertCount(0,$this->get('/')->viewData('featuredPublications'));
        for($i=0;$i<4;$i++){
            $store=Store::create(['name'=>'Extra '.$i,'url'=>'https://extra'.$i.'.example','platform'=>'shopify','active'=>true]);
            $extra=$offer->replicate();$extra->store_id=$store->id;$extra->save();
        }
        $duplicate=$copy->replicate();$duplicate->external_id='same-disc-another-listing';$duplicate->save();
        $hidden=$offer->replicate();$hidden->external_id='hidden';$hidden->availability='out_of_stock';$hidden->save();
        $response=$this->get('/')->assertOk()->assertSee('Encuentra tu disco')->assertSee('Destacados')->assertSee('turntable-light.webp');
        $featured=$response->viewData('featuredPublications');$this->assertCount(1,$featured);$this->assertSame($offer->album_id,$featured->first()->album_id);
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xp=new \DOMXPath($dom);
        $this->assertSame(1,$xp->query('//h1')->length);$this->assertSame(1,$xp->query('//input[@id="home-query"]')->length);
        $this->assertSame(0,$xp->query('//span[@class="cover-discount"]')->length);
        $this->assertSame(1,$xp->query('//a[contains(@class,"featured-card")]')->length);
        $this->assertStringContainsString('6 tiendas',$xp->query('//a[contains(@class,"featured-card")]')->item(0)->textContent);
        $filtered=$this->get('/?q=Artist')->assertOk();$this->assertCount(0,$filtered->viewData('featuredPublications'));
    }
}
