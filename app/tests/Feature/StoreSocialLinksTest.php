<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Store,User,Album,Offer};
use App\Services\{StoreClient,CatalogDiscovery};
class StoreSocialLinksTest extends TestCase {
    use RefreshDatabase;
    private function data(array $extra=[]):array {return $extra+['name'=>'Mi tienda','url'=>'https://shop.example','platform'=>'woocommerce','currency'=>'MXN','default_condition'=>'unknown','interval_hours'=>48,'active'=>1];}
    private function xpath($response):\DOMXPath {$dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());return new \DOMXPath($dom);}
    public function test_admin_can_save_show_and_remove_social_profiles():void {
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);$this->app->instance(StoreClient::class,$client);
        $this->actingAs(User::factory()->create());
        $links=['instagram_url'=>'https://www.instagram.com/tienda/','facebook_url'=>'https://facebook.com/tienda','tiktok_url'=>'https://www.tiktok.com/@tienda','youtube_url'=>'https://www.youtube.com/@tienda'];
        $this->post(route('stores.store'),$this->data($links))->assertSessionHasNoErrors()->assertRedirect();$store=Store::firstOrFail();
        $this->get(route('stores.edit',$store))->assertOk()->assertSee('name="instagram_url"',false)->assertSee('https://www.tiktok.com/@tienda');
        $xp=$this->xpath($this->get(app(CatalogDiscovery::class)->storePath($store))->assertOk());
        $this->assertSame(4,$xp->query('//nav[@class="shop-socials"]/a')->length);
        foreach($links as $field=>$url){$this->assertSame($url,$store->$field);$node=$xp->query('//nav[@class="shop-socials"]/a[@href="'.$url.'"]')->item(0);$this->assertNotNull($node);$this->assertSame('_blank',$node->getAttribute('target'));$this->assertStringContainsString('noopener',$node->getAttribute('rel'));}
        $this->put(route('stores.update',$store),$this->data(array_fill_keys(array_keys($links),'')))->assertSessionHasNoErrors();
        $this->assertNull($store->fresh()->instagram_url);$xp=$this->xpath($this->get(app(CatalogDiscovery::class)->storePath($store))->assertOk());$this->assertSame(0,$xp->query('//nav[@class="shop-socials"]')->length);
    }
    public function test_profiles_reject_other_domains_and_unsafe_links_and_require_admin():void {
        $this->post(route('stores.store'),$this->data(['instagram_url'=>'https://instagram.com/tienda']))->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        foreach(['https://instagram.com.evil.example/tienda','javascript:alert(1)','https://facebook.com/tienda','http://instagram.com/tienda','https://user:pass@instagram.com/tienda'] as $url)$this->post(route('stores.store'),$this->data(['instagram_url'=>$url]))->assertSessionHasErrors('instagram_url');
        $this->assertDatabaseCount('stores',0);
    }
    public function test_format_counters_filter_the_same_store_preserve_search_and_reset_pagination():void {
        $store=Store::create($this->data());$other=Store::create($this->data(['name'=>'Otra','url'=>'https://other.example']));
        foreach([[$store,'cd'],[$store,'vinyl'],[$other,'cd']] as [$shop,$format]){
            $album=Album::create(['artist'=>'Artista','title'=>'Disco '.$format,'match_key'=>uniqid()]);
            Offer::create(['store_id'=>$shop->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>$album->title,'format'=>$format,'condition'=>'new','price'=>10000,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>$shop->url.'/disc']);
        }
        $path=app(CatalogDiscovery::class)->storePath($store);$xp=$this->xpath($this->get($path.'?q=Disco&condition=new&sort=price_asc&format=vinyl')->assertOk());
        foreach(['cd','vinyl','total'] as $format){
            $label=$format==='total'?'Ver todos los discos':'Filtrar por '.($format==='cd'?'CDs':'Vinilos');
            $href=$xp->evaluate('string(//a[@aria-label="'.$label.'"]/@href)');$this->assertNotEmpty($href);parse_str(parse_url($href,PHP_URL_QUERY)??'',$query);
            $this->assertSame('Disco',$query['q']);$this->assertSame('new',$query['condition']);$this->assertSame('price_asc',$query['sort']);$this->assertArrayNotHasKey('page',$query);
            if($format==='total')$this->assertArrayNotHasKey('format',$query);else $this->assertSame($format,$query['format']);
            $response=$this->get($href)->assertOk();$this->assertSame($format==='total'?2:1,$response->viewData('publications')->total());
            foreach($response->viewData('publications') as $publication)$this->assertSame($store->id,$publication->album->offers->first()->store_id);
        }
        $this->assertSame('true',$xp->evaluate('string(//a[@aria-label="Filtrar por Vinilos"]/@aria-current)'));
    }
}
