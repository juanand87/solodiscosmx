<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Store,Album,Offer};
use App\Services\CatalogDiscovery;
class StoreDirectoryDesignTest extends TestCase {
    use RefreshDatabase;
    private function store(string $name,array $extra=[]):Store {return Store::create($extra+['name'=>$name,'url'=>'https://'.uniqid().'.example','platform'=>'woocommerce','active'=>true]);}
    private function offer(Store $store,string $format='cd',?Album $album=null,array $extra=[]):Offer {
        $album??=Album::create(['artist'=>'Artista','title'=>uniqid('Album'),'match_key'=>uniqid()]);
        return Offer::create($extra+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>$album->title,'format'=>$format,'condition'=>'new','price'=>10000,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/disc']);
    }
    public function test_compact_cards_count_distinct_public_albums_per_format_and_link_to_matching_results():void {
        $store=$this->store('Primera');$first=$this->offer($store);$this->offer($store,'cd',$first->album,['condition'=>'used']);$this->offer($store,'vinyl',$first->album);
        $this->offer($store,'cd',null,['availability'=>'out_of_stock']);$this->offer($store,'cd',null,['checked_at'=>now()->subDays(8)]);$this->offer($store,'cd',null,['excluded_reason'=>'Excluded']);
        $hidden=$this->store('Limitada',['portal_limited'=>true,'catalog_visibility_percent'=>0]);$this->offer($hidden);$this->store('Pendiente');$this->offer($this->store('Pausada',['active'=>false]));
        $response=$this->get('/tiendas-de-discos')->assertOk();$rows=$response->viewData('publicStores');$this->assertCount(3,$rows);
        $this->assertSame(1,$rows->firstWhere('id',$store->id)->cd_count);$this->assertSame(1,$rows->firstWhere('id',$store->id)->vinyl_count);$this->assertSame(0,$rows->firstWhere('id',$hidden->id)->publication_count);
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xp=new \DOMXPath($dom);$this->assertSame(3,$xp->query('//article[@class="directory-card"]')->length);
        $path=app(CatalogDiscovery::class)->storePath($store);
        foreach(['cd','vinyl'] as $format){$this->assertSame(1,$xp->query('//div[@class="directory-counts"]/a[contains(@href,"'.$path.'?format='.$format.'")]')->length);$catalog=$this->get($path.'?format='.$format)->assertOk();$this->assertSame(1,$catalog->viewData('publications')->total());}
        $response->assertDontSee('Pausada')->assertDontSee('Comuna')->assertSee('Sin discos disponibles por ahora');
    }
    public function test_search_sort_and_empty_state_keep_all_active_stores_and_do_not_create_indexable_duplicates():void {
        $a=$this->store('Alfa');$b=$this->store('Beta');$this->offer($a);$this->offer($b);$this->offer($b,'vinyl');$this->store('Sin discos');
        $sorted=$this->get('/tiendas-de-discos?sort=products')->assertOk();$this->assertSame(['Beta','Alfa','Sin discos'],$sorted->viewData('publicStores')->pluck('name')->all());
        $sorted->assertSee('noindex, follow');$result=$this->get('/tiendas-de-discos?q=BETA')->assertOk();$this->assertSame(['Beta'],$result->viewData('publicStores')->pluck('name')->all());
        $this->get('/tiendas-de-discos?q=NoExiste')->assertOk()->assertSee('No encontramos tiendas con ese nombre');
        $this->get('/tiendas-de-discos?sort=invalid')->assertSessionHasErrors('sort');$this->get('/tiendas-de-discos?page=2')->assertNotFound();
    }
}
