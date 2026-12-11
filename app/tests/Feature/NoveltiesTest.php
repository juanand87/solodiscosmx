<?php
namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\{Album,Offer,Store};
use App\Services\OfferEvents;

class NoveltiesTest extends TestCase {
    use RefreshDatabase;

    private function offer(string $title,array $changes=[]): Offer {
        $store=Store::create(['name'=>$title,'url'=>'https://'.strtolower($title).'.example','platform'=>'shopify','active'=>true]);
        $album=Album::create(['match_key'=>hash('sha256',$title),'artist'=>'Artist','title'=>$title]);
        return Offer::create(array_merge(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>$title,'title'=>$title,'url'=>$store->url.'/product',
            'format'=>'cd','condition'=>'new','price'=>10000,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now()],$changes));
    }
    private function returned(Offer $offer,string $date): void {
        DB::table('offer_events')->insert(['event_key'=>'return:'.$offer->id.':'.$date,'offer_id'=>$offer->id,'store_id'=>$offer->store_id,
            'type'=>'restocked','occurred_at'=>$date,'availability'=>'in_stock','previous_availability'=>'out_of_stock','historical'=>true]);
    }
    public function test_novelties_show_real_returns_from_all_history_latest_first_without_duplicates(): void {
        $old=$this->offer('Old');$new=$this->offer('New');$this->offer('Initial');
        $sold=$this->offer('Sold',['availability'=>'out_of_stock']);
        $hidden=$this->offer('Hidden');$hidden->store->update(['portal_limited'=>true,'catalog_visibility_percent'=>0]);
        $this->returned($old,now()->subYear()->toDateTimeString());
        $this->returned($new,now()->subHours(2)->toDateTimeString());
        $this->returned($new,now()->subHour()->toDateTimeString());
        $this->returned($sold,now()->subMinutes(20)->toDateTimeString());
        $this->returned($hidden,now()->subMinutes(10)->toDateTimeString());
        $page=$this->get('/novedades')->assertOk()->assertSee('Novedades')->assertSee('De vuelta');
        $items=$page->viewData('publications');
        $this->assertSame(2,$items->total());$this->assertSame([$new->album_id,$old->album_id],$items->pluck('album_id')->all());
        $page->assertSee('name="robots" content="index, follow,',false);
        $this->assertSame(0,$this->get('/novedades?format=vinyl')->assertOk()->viewData('publications')->total());
        $this->assertSame(1,$this->get('/novedades?q=Old')->assertOk()->viewData('publications')->total());
        $this->get('/novedades?page=2')->assertNotFound();
        $this->get('/novedades?format=dvd')->assertRedirect()->assertSessionHasErrors('format');
        $home=$this->get('/')->assertOk();
        $this->assertMatchesRegularExpression('/>CDs<\/a><a[^>]+>Novedades<\/a>/', $home->getContent());
        $this->get('/sitemap-paginas.xml')->assertOk()->assertSee('/novedades');
        $back='/novedades?format=cd';
        $this->get(\App\Services\AlbumUrl::route([$new->album_id,'cd','return_to'=>$back]))->assertOk()->assertViewHas('backUrl',$back);
    }
    public function test_observation_backfill_and_future_stock_updates_feed_novelties(): void {
        $offer=$this->offer('History');
        foreach([['out_of_stock',now()->subMonths(3)],['in_stock',now()->subMonths(2)]] as [$availability,$at]) {
            DB::table('offer_observations')->insert(['offer_id'=>$offer->id,'price'=>10000,'currency'=>'MXN','availability'=>$availability,'created_at'=>$at]);
        }
        app(OfferEvents::class)->backfill();app(OfferEvents::class)->backfill();
        $this->assertSame(1,$this->get('/novedades')->assertOk()->viewData('publications')->total());
        $this->assertSame(1,DB::table('offer_events')->where('type','restocked')->count());
        $future=$this->offer('Future');
        app(OfferEvents::class)->record($future,['availability'=>'out_of_stock','price'=>10000,'currency'=>'MXN'],
            ['availability'=>'in_stock','price'=>10000,'currency'=>'MXN','created_at'=>now()->toDateTimeString()],999,false);
        $items=$this->get('/novedades')->assertOk()->viewData('publications');
        $this->assertSame(2,$items->total());$this->assertSame($future->album_id,$items->first()->album_id);
    }
}
