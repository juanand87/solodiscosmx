<?php

namespace Tests\Feature;

use App\Models\{Album,Offer,OutboundClick,Store,StoreAccount,User};
use App\Services\ClickGeolocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{File,Http};
use Tests\TestCase;

class ClickGeolocationTest extends TestCase
{
    use RefreshDatabase;
    private ?string $temporaryDirectory=null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['geolocation.database'=>__DIR__.'/../Fixtures/geoip/GeoIP2-City-Test.mmdb']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if($this->temporaryDirectory){File::delete(glob($this->temporaryDirectory.'/*'));rmdir($this->temporaryDirectory);}
        parent::tearDown();
    }

    private function click(?string $ip='2.125.160.216'): OutboundClick
    {
        $store=Store::create(['name'=>'Geo shop','url'=>'https://geo.example','platform'=>'shopify','currency'=>'MXN','active'=>true]);
        return OutboundClick::create(['store_id'=>$store->id,'product_title'=>'Existing click','format'=>'cd','clicked_at'=>now(),'ip'=>$ip,'masked_ip'=>'2.125.160.*','source'=>'Directo','device'=>'Escritorio','browser'=>'Firefox','os'=>'Windows']);
    }

    public function test_local_database_resolves_ipv4_ipv6_and_stores_no_coordinates(): void
    {
        $location=app(ClickGeolocation::class)->lookup('2.125.160.216');
        $this->assertSame('Boxford',$location['city']);
        $this->assertNotEmpty($location['region']);$this->assertNotEmpty($location['country']);
        $this->assertSame(['city','region','country','location_checked_at'],array_keys($location));
        $this->assertNotEmpty(app(ClickGeolocation::class)->lookup('2001:218::')['country']);
        foreach(['127.0.0.1','10.0.0.1','::1','not-an-ip',null] as $ip){
            $this->assertNull(app(ClickGeolocation::class)->lookup($ip)['city']);
        }
        Http::assertNothingSent();
    }

    public function test_backfill_preserves_clicks_and_masks_ip_in_store_portal(): void
    {
        $click=$this->click();
        $old=$this->click();$old->update(['clicked_at'=>now()->subDays(31)]);
        $this->artisan('clicks:locate')->assertExitCode(0);
        $this->assertSame('Boxford',$click->fresh()->city);
        $this->assertNull($old->fresh()->city);
        $this->assertDatabaseCount('outbound_clicks',2);
        $this->actingAs(User::factory()->create(),'web')->get(route('statistics.clicks'))->assertOk()->assertSee('Ubicación aproximada')->assertSee('Boxford')->assertSee('2.125.160.216')->assertSee('https://db-ip.com/',false);
        $account=new StoreAccount(['name'=>'Manager','email'=>'manager@geo.example','password'=>'ExamplePassword123']);
        $account->store_id=$click->store_id;$account->email_verified_at=now();$account->save();
        $response=$this->actingAs($account,'store')->get(route('portal.statistics.clicks'))->assertOk()->assertSee('Boxford')->assertSee('2.125.160.*')->assertDontSee('2.125.160.216');
        $this->assertArrayNotHasKey('ip',$response->viewData('clicks')->first()->getAttributes());
        Http::assertNothingSent();
    }

    public function test_new_click_gets_location_and_missing_database_does_not_interrupt_capture(): void
    {
        $seed=$this->click();$store=Store::find($seed->store_id);$seed->delete();
        $album=Album::create(['artist'=>'Geo Artist','title'=>'Geo Album','match_key'=>'geo-album']);
        $offer=Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'title'=>'Geo Disc','external_id'=>'1','url'=>$store->url.'/disc','price'=>10000,'currency'=>'MXN','format'=>'cd','condition'=>'new','availability'=>'in_stock','checked_at'=>now()]);
        $this->withServerVariables(['REMOTE_ADDR'=>'2.125.160.216'])->withHeader('User-Agent','Mozilla/5.0 Firefox/130.0')->get(route('offers.visit',$offer))->assertRedirect($offer->url);
        $this->assertDatabaseHas('outbound_clicks',['offer_id'=>$offer->id,'city'=>'Boxford']);
        config(['geolocation.database'=>__DIR__.'/missing.mmdb']);
        $this->travel(61)->seconds();
        $this->get(route('offers.visit',$offer))->assertRedirect($offer->url);
        $this->assertDatabaseCount('outbound_clicks',2);
        $this->assertNull(OutboundClick::latest('id')->first()->city);
        Http::assertNothingSent();
    }

    public function test_failed_update_preserves_database_and_successful_update_backfills_existing_click(): void
    {
        $fixture=file_get_contents(config('geolocation.database'));
        $this->temporaryDirectory=sys_get_temp_dir().'/solodiscos-geoip-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->temporaryDirectory);
        $target=$this->temporaryDirectory.'/city.mmdb';file_put_contents($target,$fixture);
        config(['geolocation.database'=>$target]);
        $valid=false;
        Http::fake(['https://download.db-ip.com/*'=>function()use(&$valid,$fixture){
            return Http::response($valid?gzencode($fixture):'not gzip');
        }]);
        $this->artisan('geoip:update')->assertExitCode(1);
        $this->assertSame($fixture,file_get_contents($target));
        $valid=true;
        $click=$this->click();
        $kernel=app(\Illuminate\Contracts\Console\Kernel::class);
        $status=$kernel->call('geoip:update');
        $this->assertSame(0,$status,$kernel->output());
        $this->assertSame('Boxford',$click->fresh()->city);
        $this->assertSame([$target],glob($this->temporaryDirectory.'/*'));
    }
}
