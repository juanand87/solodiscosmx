<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Schema};
use App\Models\{Album,Offer,Store,StoreAccount,User,OutboundClick};
class ClickDetailsTest extends TestCase {
    use RefreshDatabase;
    private function offer(string $host='shop.example'): Offer {
        $store=Store::create(['name'=>$host,'url'=>'https://'.$host,'platform'=>'shopify','currency'=>'MXN','active'=>true]);
        $album=Album::create(['artist'=>'Artist','title'=>'Album '.$host,'match_key'=>$host]);
        return Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'title'=>'Disc '.$host,'external_id'=>'1','url'=>$store->url.'/disc','price'=>10000,'currency'=>'MXN','format'=>'cd','condition'=>'new','availability'=>'in_stock','checked_at'=>now()]);
    }
    public function test_click_records_encrypted_ip_sanitized_source_and_device_with_existing_deduplication(): void {
        $offer=$this->offer();$this->withHeader('User-Agent','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0');
        $this->withServerVariables(['REMOTE_ADDR'=>'203.0.113.42']);
        $landing=$this->withHeader('Referer','https://www.google.com/search?q=private-term')->get(route('catalog',['utm_campaign'=>'lanzamiento','utm_medium'=>'organic']))->assertOk();
        $this->withCookie(config('session.cookie'),$landing->getCookie(config('session.cookie'))->getValue());
        $first=$this->withHeader('Referer',route('album',[$offer->album_id,'cd']).'?secret=private-value')->get(route('offers.visit',$offer))->assertRedirect($offer->url);
        $this->withCookie(config('session.cookie'),$first->getCookie(config('session.cookie'))->getValue());
        $this->get(route('offers.visit',$offer))->assertRedirect();
        $this->assertDatabaseCount('outbound_clicks',1);$this->assertEquals(1,DB::table('engagement_days')->where('kind','click')->sum('total'));
        $click=OutboundClick::first();$this->assertSame('203.0.113.42',$click->ip);$this->assertNotSame('203.0.113.42',DB::table('outbound_clicks')->value('ip'));
        $this->assertSame('203.0.113.*',$click->masked_ip);$this->assertSame('www.google.com',$click->source);$this->assertSame('Chrome',$click->browser);$this->assertSame('Windows',$click->os);
        $this->assertSame('lanzamiento',$click->campaign);$this->assertSame('/',$click->landing_path);$this->assertStringNotContainsString('secret',$click->page_path);$this->assertArrayNotHasKey('ip',$click->toArray());
    }
    public function test_admin_sees_complete_ip_but_store_only_its_own_masked_records(): void {
        $own=$this->offer();$other=$this->offer('foreign.example');
        foreach([$own,$other] as $offer)OutboundClick::create(['store_id'=>$offer->store_id,'offer_id'=>$offer->id,'product_title'=>$offer->title,'format'=>'cd','clicked_at'=>now(),'ip'=>'203.0.113.42','masked_ip'=>'203.0.113.*','source'=>'Directo / no informado','device'=>'Móvil','browser'=>'Safari','os'=>'iOS']);
        $this->get(route('statistics.clicks'))->assertRedirect(route('login'));$this->get(route('portal.statistics.clicks'))->assertRedirect(route('portal.login'));
        $this->actingAs(User::factory()->create(),'web')->get(route('statistics.clicks'))->assertOk()->assertSee('203.0.113.42')->assertSee($other->title)->assertHeader('Cache-Control','no-store, private');
        $account=new StoreAccount(['name'=>'Manager','email'=>'manager@shop.example','password'=>'ExamplePassword123']);$account->store_id=$own->store_id;$account->email_verified_at=now();$account->save();
        $response=$this->actingAs($account,'store')->get(route('portal.statistics.clicks',['store_id'=>$other->store_id]))->assertOk()->assertSee('203.0.113.*')->assertDontSee('203.0.113.42')->assertSee($own->title)->assertDontSee($other->title);
        $this->assertArrayNotHasKey('ip',$response->viewData('clicks')->first()->getAttributes());
        $this->get(route('portal.statistics.clicks',['offer_id'=>$other->id]))->assertViewHas('clicks',fn($p)=>$p->total()===0);
    }
    public function test_prune_preserves_aggregates_and_filters_expired_details_even_before_scheduler_runs(): void {
        $offer=$this->offer();
        foreach([now(),now()->subDays(31)] as $when)OutboundClick::create(['store_id'=>$offer->store_id,'product_title'=>'Old or new','format'=>'cd','clicked_at'=>$when,'source'=>'Directo','device'=>'Escritorio','browser'=>'Firefox','os'=>'Linux']);
        $this->actingAs(User::factory()->create(),'web')->get(route('statistics.clicks',['from'=>now()->subDays(60)->toDateString()]))->assertViewHas('clicks',fn($p)=>$p->total()===1);
        $this->artisan('clicks:prune')->assertExitCode(0);$this->assertDatabaseCount('outbound_clicks',1);
        $this->assertSame('2001:0db8:abcd::/48',\App\Services\ClickDetails::mask('2001:db8:abcd:1234::1'));
    }
    public function test_missing_detail_table_and_bot_requests_do_not_break_redirects(): void {
        $offer=$this->offer();$this->withHeader('User-Agent','Googlebot')->get(route('offers.visit',$offer))->assertRedirect();$this->assertDatabaseCount('outbound_clicks',0);
        Schema::drop('outbound_clicks');$this->withHeader('User-Agent','Mozilla/5.0')->get(route('offers.visit',$offer))->assertRedirect($offer->url);
    }
    public function test_repair_recreates_missing_table_despite_original_migration_being_recorded(): void {
        $offer=$this->offer();
        $this->assertDatabaseHas('migrations',['migration'=>'2026_11_28_235000_create_outbound_clicks']);
        Schema::drop('outbound_clicks');
        DB::table('migrations')->where('migration','2026_11_29_010000_repair_outbound_clicks_table')->delete();
        $this->artisan('migrate',['--path'=>'database/migrations/2026_11_29_010000_repair_outbound_clicks_table.php','--force'=>true])->assertExitCode(0);
        $this->assertTrue(Schema::hasTable('outbound_clicks'));
        $this->actingAs(User::factory()->create(),'web')->get(route('statistics.clicks',['from'=>'2026-10-30','to'=>'2026-11-28','store_id'=>$offer->store_id]))->assertOk();
        $this->assertDatabaseHas('migrations',['migration'=>'2026_11_28_235000_create_outbound_clicks']);
    }
    public function test_repair_and_its_rollback_preserve_existing_click_history(): void {
        $offer=$this->offer();
        $click=OutboundClick::create(['store_id'=>$offer->store_id,'product_title'=>'Preserved click','format'=>'cd','clicked_at'=>now(),'ip'=>'203.0.113.42','source'=>'Directo','device'=>'Escritorio','browser'=>'Firefox','os'=>'Linux']);
        $repair=require database_path('migrations/2026_11_29_010000_repair_outbound_clicks_table.php');
        $repair->up();$repair->up();$repair->down();
        $this->assertDatabaseCount('outbound_clicks',1);
        $this->assertSame('203.0.113.42',$click->fresh()->ip);
    }
    public function test_aggregate_failure_does_not_prevent_saving_click_details(): void {
        $offer=$this->offer();Schema::drop('engagement_days');
        $this->withHeader('User-Agent','Mozilla/5.0 Chrome/130.0')->get(route('offers.visit',$offer))->assertRedirect($offer->url);
        $this->assertDatabaseHas('outbound_clicks',['offer_id'=>$offer->id,'store_id'=>$offer->store_id]);
    }
    public function test_diagnostics_do_not_create_clicks_and_trace_staff_exclusion_without_personal_data(): void {
        $offer=$this->offer();
        $this->artisan('clicks:diagnose',['--store'=>$offer->store->name,'--watch'=>true])
            ->expectsOutput('Detalles guardados: 0')->assertExitCode(0);
        \Illuminate\Support\Facades\Log::spy();
        $this->actingAs(User::factory()->create(),'web')->withHeader('User-Agent','Mozilla/5.0')->get(route('offers.visit',$offer))->assertRedirect();
        \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->with('Outbound click diagnostic',[
            'store_id'=>$offer->store_id,'offer_id'=>$offer->id,'status'=>'excluded_authenticated_admin',
        ])->once();
        $this->assertDatabaseCount('outbound_clicks',0);
    }
}
