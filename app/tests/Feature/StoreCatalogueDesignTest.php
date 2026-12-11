<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Store,Album,Offer};
use App\Services\CatalogDiscovery;
class StoreCatalogueDesignTest extends TestCase {
    use RefreshDatabase;
    private function store(string $name='Mi tienda',array $extra=[]):Store {return Store::create($extra+['name'=>$name,'url'=>'https://'.uniqid().'.example','platform'=>'woocommerce','currency'=>'MXN','active'=>true]);}
    private function offer(Store $store,string $title,int $price=20000,string $format='cd',?Album $album=null,array $extra=[]):Offer {
        $album??=Album::create(['artist'=>'Artista','title'=>$title,'match_key'=>uniqid()]);
        return Offer::create($extra+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>$title,'format'=>$format,'condition'=>'new','currency'=>'MXN','price'=>$price,'availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/producto','image'=>$store->url.'/cover.jpg']);
    }
    private function path(Store $store):string {return app(CatalogDiscovery::class)->storePath($store);}
    private function xpath($response):\DOMXPath {$dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());return new \DOMXPath($dom);}
    public function test_cards_show_own_store_price_but_count_distinct_public_competitors():void {
        $store=$this->store();$own=$this->offer($store,'Disco');$this->offer($store,'Duplicado',21000,'cd',$own->album);
        $this->offer($store,'Vinilo',30000,'vinyl',$own->album);$other=$this->store('Otra');
        $this->offer($other,'Disco',10000,'cd',$own->album);$this->offer($other,'Disco',5000,'cd',$own->album);
        $this->offer($this->store('Pausada',['active'=>false]),'Disco',1000,'cd',$own->album);
        $this->offer($this->store('Oculta',['portal_limited'=>true,'catalog_visibility_percent'=>0]),'Disco',500,'cd',$own->album);
        $response=$this->get($this->path($store))->assertOk();$this->assertSame(2,$response->viewData('publications')->total());
        $this->assertSame(['total'=>2,'cd'=>1,'vinyl'=>1],$response->viewData('storeSummary'));
        $xp=$this->xpath($response);$card='//a[@data-album-id="'.$own->album_id.'" and @data-format="cd"]';
        $this->assertStringContainsString('$20,000.00',$xp->evaluate('string('.$card.')'));$this->assertStringNotContainsString('$5,000.00',$xp->evaluate('string('.$card.')'));
        $this->assertStringContainsString('Comparar (2 tiendas)',$xp->evaluate('string('.$card.')'));
        $this->assertSame($own->image,$xp->evaluate('string('.$card.'//img/@src)'));
        $this->assertStringContainsString('Precio único',$xp->evaluate('string(//a[@data-format="vinyl"])'));
    }
    public function test_filters_preserve_store_scope_condition_comparison_and_return_url():void {
        $store=$this->store();$own=$this->offer($store,'Buscado');$this->offer($store,'Otro',9000,'vinyl');$this->offer($store,'Usado',8000,'cd',null,['condition'=>'used']);
        $other=$this->store('Otra');$this->offer($other,'Buscado',12000,'cd',$own->album);$this->offer($this->store('Usados'),'Buscado',1000,'cd',$own->album,['condition'=>'used']);
        $path=$this->path($store);$response=$this->get($path.'?q=Buscado&format=cd&condition=new&sort=price_asc')->assertOk();
        $this->assertSame(1,$response->viewData('publications')->total());$response->assertSee('Comparar (2 tiendas)')->assertDontSee('PRIVATE-FOLIO');
        $xp=$this->xpath($response);$href=$xp->evaluate('string(//a[@data-catalog-product]/@href)');parse_str(parse_url($href,PHP_URL_QUERY),$query);
        $this->assertSame('new',$query['condition']);$this->assertSame($path.'?q=Buscado&format=cd&condition=new&sort=price_asc',$query['return_to']);
        $this->assertSame('noindex, follow',$xp->evaluate('string(//meta[@name="robots"]/@content)'));
        $this->get($path.'?q=NoExiste')->assertOk()->assertSee('No hay discos disponibles con estos filtros');
        $this->get($path.'?sort=invalid')->assertSessionHasErrors('sort');
    }
    public function test_price_and_recent_orders_use_own_publications_and_sorting_retains_pagination():void {
        $store=$this->store();$a=$this->offer($store,'A',20000,'cd',null,['created_at'=>now()->subDays(3)]);$b=$this->offer($store,'B',10000,'cd',null,['created_at'=>now()->subDay()]);
        $this->offer($this->store(),'A',1000,'cd',$a->album);$path=$this->path($store);
        foreach(['price_asc'=>[$b->album_id,$a->album_id],'price_desc'=>[$a->album_id,$b->album_id],'recent'=>[$b->album_id,$a->album_id]] as $sort=>$ids)
            $this->assertSame($ids,$this->get($path.'?sort='.$sort)->viewData('publications')->pluck('album_id')->all());
        for($i=0;$i<25;$i++)$this->offer($store,'Disco '.$i,30000+$i);
        $response=$this->get($path.'?format=cd&sort=price_asc')->assertOk();$page=$response->viewData('publications');
        $this->assertStringContainsString('sort=price_asc',$page->url(2));$this->assertStringContainsString('format=cd',$page->url(2));
        $this->assertCount(2,$this->get($path.'?format=cd&sort=price_asc&page=2')->viewData('publications'));
    }
    public function test_limited_store_totals_and_cards_do_not_reveal_hidden_products():void {
        $store=$this->store('Limitada',['portal_limited'=>true,'catalog_visibility_percent'=>50]);
        for($i=0;$i<6;$i++)$this->offer($store,'Disco '.$i);
        $response=$this->get($this->path($store))->assertOk();$this->assertSame(['total'=>3,'cd'=>3,'vinyl'=>0],$response->viewData('storeSummary'));
        $this->assertSame(3,$response->viewData('publications')->total());$response->assertDontSee('Disco 5');
    }
}
