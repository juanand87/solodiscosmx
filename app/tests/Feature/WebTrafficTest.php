<?php
namespace Tests\Feature;

use App\Models\{Album,Offer,Store,User};
use App\Services\WebTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache,DB};
use Tests\TestCase;

class WebTrafficTest extends TestCase
{
    use RefreshDatabase;
    private array $agent=['User-Agent'=>'Mozilla/5.0 Mobile Safari/604.1'];
    private function product():Offer {
        $store=Store::create(['name'=>'Store','url'=>'https://shop.example','active'=>true,'platform'=>'shopify']);
        $album=Album::create(['artist'=>'Queen','title'=>'Jazz','match_key'=>'queen-jazz']);
        return Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>'1','title'=>'Queen Jazz','format'=>'cd','condition'=>'new','price'=>10000,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>'https://shop.example/disc']);
    }
    public function test_first_public_page_counts_one_browser_daily_and_cookie_avoids_repeated_database_work():void {
        $this->travelTo(now(config('app.timezone'))->setDate(2026,12,2)->setTime(23,50));
        $first=$this->get('/contacto',$this->agent)->assertOk()->assertCookie(WebTraffic::COOKIE);
        $marker=$first->getCookie(WebTraffic::COOKIE)->getValue();
        $this->assertDatabaseCount('web_traffic_days',0);
        $this->withCookie(WebTraffic::COOKIE,$marker);
        $confirmed=$this->post(route('traffic.confirm'),[],$this->agent)->assertNoContent();
        $this->post(route('traffic.confirm'),[],$this->agent)->assertNoContent();
        $this->withCookie(WebTraffic::COOKIE,$confirmed->getCookie(WebTraffic::COOKIE)->getValue())->get('/politicas/compras',$this->agent)->assertOk()->assertDontSee('visita/confirmar');
        $this->assertSame(1,(int)DB::table('web_traffic_days')->sum('confirmed'));
        DB::enableQueryLog();$this->get('/contacto',$this->agent)->assertOk();
        $queries=DB::getQueryLog();DB::disableQueryLog();
        $this->assertCount(0,array_filter($queries,fn($q)=>str_contains($q['query'],'web_traffic_days')||str_contains($q['query'],'web_search_days')));
        $this->travel(20)->minutes();
        $next=$this->get('/contacto',$this->agent)->assertOk();
        $this->withCookie(WebTraffic::COOKIE,$next->getCookie(WebTraffic::COOKIE)->getValue())->post(route('traffic.confirm'),[],$this->agent)->assertNoContent();
        $this->assertSame(2,(int)DB::table('web_traffic_days')->sum('confirmed'));
        $this->assertSame(['2026-12-02','2026-12-03'],DB::table('web_traffic_days')->orderBy('day')->pluck('day')->all());
    }
    public function test_first_requests_with_same_session_are_not_double_counted_before_cookie_returns():void {
        $first=$this->get('/contacto',$this->agent)->assertOk();
        $session=$first->getCookie(config('session.cookie'))->getValue();
        $second=$this->withCookie(config('session.cookie'),$session)->get('/politicas/compras',$this->agent)->assertOk();
        foreach ([$first,$second] as $page) {
            $this->withCookie(WebTraffic::COOKIE,$page->getCookie(WebTraffic::COOKIE)->getValue())->post(route('traffic.confirm'),[],$this->agent)->assertNoContent();
        }
        $this->assertSame(1,(int)DB::table('web_traffic_days')->sum('confirmed'));
    }
    public function test_all_search_terms_are_counted_in_small_daily_aggregates_and_zero_results_are_recorded():void {
        $this->product();
        $this->get('/?q=Queen&format=cd&condition=new',$this->agent)->assertOk();
        $this->get('/?q=Queen&format=cd&condition=new&sort=artist',$this->agent)->assertOk();
        $this->assertSame(1,(int)DB::table('web_search_days')->sum('total'));
        $this->travel(31)->seconds();
        $this->get('/?q=QUEEN&format=cd&condition=new',$this->agent)->assertOk();
        $this->get('/?q=neverfound',$this->agent)->assertOk();
        $this->assertSame(2,DB::table('web_search_days')->count());
        $this->assertSame(3,(int)DB::table('web_search_days')->sum('total'));
        $this->assertSame(2,(int)DB::table('web_search_days')->where('term','queen')->value('total'));
        $this->assertSame(1,(int)DB::table('web_search_days')->where('term','neverfound')->value('no_results'));
        $this->assertSame(3,(int)DB::table('web_traffic_days')->sum('searches'));
        $this->getJson('/buscar/artistas?q=queen',$this->agent)->assertOk();
        $this->get('/?q=Queen&page=2',$this->agent)->assertNotFound();
        $this->assertSame(3,(int)DB::table('web_search_days')->sum('total'));
    }
    public function test_bots_prefetch_private_pages_and_staff_are_excluded():void {
        $this->get('/contacto',['User-Agent'=>'Googlebot'])->assertOk()->assertDontSee('navigator.webdriver');
        $this->get('/contacto',$this->agent+['Purpose'=>'prefetch'])->assertOk();
        $this->get('/login',$this->agent)->assertOk();
        $this->get('/missing',$this->agent)->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/contacto',$this->agent)->assertOk()->assertDontSee('navigator.webdriver');
        $this->assertDatabaseHas('web_traffic_days',['bot_requests'=>1,'confirmed'=>0]);
        $this->assertSame(0,DB::table('web_search_days')->count());
    }
    public function test_store_filters_and_admin_report_are_private_and_do_not_count_the_admin_as_a_visit():void {
        $offer=$this->product();$path=app(\App\Services\CatalogDiscovery::class)->storePath($offer->store);
        $page=$this->get($path.'?q=Queen&format=cd',$this->agent)->assertOk();
        $this->withCookie(WebTraffic::COOKIE,$page->getCookie(WebTraffic::COOKIE)->getValue())->post(route('traffic.confirm'),[],$this->agent)->assertNoContent();
        $row=DB::table('web_search_days')->first();
        $this->assertSame('public-stores.show',$row->source);$this->assertSame($offer->store_id,(int)$row->store_id);
        $filters=['from'=>now()->toDateString(),'to'=>now()->toDateString(),'store_id'=>$offer->store_id,'format'=>'cd'];
        $report=app(WebTraffic::class)->report($filters);$this->assertSame(1,$report['searches']);$this->assertSame(1,$report['confirmed']);
        $filters['format']='vinyl';$this->assertSame(0,app(WebTraffic::class)->report($filters)['searches']);
        $this->get('/admin/estadisticas')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/estadisticas?section=audiencia',$this->agent)->assertOk()->assertSee('Visitas diarias y búsquedas del sitio web')->assertSee('queen');
        $this->assertSame(1,(int)DB::table('web_traffic_days')->sum('confirmed'));
    }
    public function test_missing_measurement_tables_do_not_break_browsing():void {
        \Illuminate\Support\Facades\Schema::drop('web_traffic_days');
        $this->get('/contacto',$this->agent)->assertOk();
    }

    public function test_different_browsers_add_visits_and_same_term_counts_without_linking_it_to_a_visitor():void {
        $service=app(WebTraffic::class);
        for($i=0;$i<2;$i++) {
            $session=new \Illuminate\Session\Store('independent_browser',new \Illuminate\Session\ArraySessionHandler(30));$session->start();
            $request=\Illuminate\Http\Request::create('/?q=queen');$request->headers->set('User-Agent',$this->agent['User-Agent']);$request->setLaravelSession($session);
            $route=new \Illuminate\Routing\Route('GET','/',fn()=>null);$route->name('catalog');$route->bind($request);$request->setRouteResolver(fn()=>$route);
            $response=new \Illuminate\Http\Response();$response->original=view('catalog',['publications'=>new \Illuminate\Pagination\LengthAwarePaginator([],0,25)]);
            $service->record($request,$response);
            $request->cookies->set(WebTraffic::COOKIE,$response->headers->getCookies()[0]->getValue());
            $service->confirm($request);
        }
        $this->assertSame(2,(int)DB::table('web_traffic_days')->sum('confirmed'));
        $this->assertSame(1,DB::table('web_search_days')->count());
        $this->assertSame(2,(int)DB::table('web_search_days')->sum('total'));
        $columns=\Illuminate\Support\Facades\Schema::getColumnListing('web_search_days');
        foreach(['visitor_id','ip','session_id','user_id','user_agent'] as $column)$this->assertNotContains($column,$columns);
    }
}
