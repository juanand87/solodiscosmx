<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue,Mail,DB};
use App\Models\{Store,StoreAccount,StoreVisibilityNotice,User,Album,Offer};
use App\Services\{StoreConditions,StoreVisibilityNotices,PortalMail,StoreClient};
use App\Jobs\SendStoreVisibilityNotice;
use App\Mail\StoreVisibilityChanged;
class StoreVisibilityNoticeTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        config(['store-portal.show_agreement' => true]);
    }
    private function store(array $extra=[]):Store {return Store::create($extra+['name'=>'Mi tienda','url'=>'https://example.com','platform'=>'woocommerce','currency'=>'MXN','default_condition'=>'unknown','active'=>true,'interval_hours'=>48]);}
    private function account(Store $store,bool $verified=true):StoreAccount {
        $account=new StoreAccount(['name'=>'Encargado','email'=>'ventas@example.com','password'=>'Password12345']);
        $account->store_id=$store->id;$account->email_verified_at=$verified?now():null;$account->save();return $account;
    }
    private function limit(Store $store,int $percent=50):StoreVisibilityNotice {
        app(StoreConditions::class)->configure($store,['portal_limited'=>true,'catalog_visibility_percent'=>$percent]);return StoreVisibilityNotice::latest('id')->firstOrFail();
    }
    private function offer(Store $store):Offer {
        $album=Album::create(['artist'=>'Artista','title'=>'Disco','match_key'=>uniqid()]);
        return Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>'Artista - Disco','format'=>'cd','condition'=>'new','availability'=>'in_stock','price'=>10000,'currency'=>'MXN','checked_at'=>now(),'url'=>$store->url.'/disco']);
    }
    private function metric(Store $store,Offer $offer,string $kind,int $total,string $day):void {
        DB::table('engagement_days')->insert(['metric_key'=>hash('sha256',uniqid()),'day'=>$day,'kind'=>$kind,'store_id'=>$store->id,'offer_id'=>$offer->id,'album_id'=>$offer->album_id,'format'=>'cd','total'=>$total]);
    }
    public function test_reduction_queues_once_and_associated_or_unchanged_visibility_does_not_send():void {
        Queue::fake();$store=$this->store();$this->account($store);$notice=$this->limit($store);
        $this->assertSame('ventas@example.com',$notice->recipient);Queue::assertPushed(SendStoreVisibilityNotice::class,1);
        app(StoreConditions::class)->configure($store,['portal_limited'=>true,'catalog_visibility_percent'=>50]);
        app(StoreConditions::class)->configure($store,['name'=>'Otro nombre']);
        $this->assertDatabaseCount('store_visibility_notices',1);
        $this->limit($store,25);$this->assertDatabaseCount('store_visibility_notices',2);
        $associated=$this->store(['url'=>'https://associated.example','commercial_agreement_active'=>true]);
        app(StoreConditions::class)->configure($associated,['portal_limited'=>true,'catalog_visibility_percent'=>10]);
        $this->assertDatabaseCount('store_visibility_notices',2);
        app(StoreConditions::class)->configure($store,['catalog_visibility_percent'=>75]);$this->assertDatabaseCount('store_visibility_notices',2);
    }
    public function test_missing_recipient_stays_pending_and_unverified_accounts_are_not_used():void {
        Queue::fake();$store=$this->store();$this->account($store,false);$notice=$this->limit($store);
        $this->assertNull($notice->recipient);$this->assertSame('pending',$notice->status);Queue::assertNothingPushed();
        $store->update(['contact_email'=>'comercial@example.com']);$this->assertTrue(app(StoreVisibilityNotices::class)->retry($notice));
        $this->assertSame('comercial@example.com',$notice->fresh()->recipient);Queue::assertPushed(SendStoreVisibilityNotice::class,1);
    }
    public function test_snapshot_filters_store_period_and_kind_and_keeps_its_original_figures():void {
        Queue::fake();$this->travelTo(now()->setDate(2026,11,30)->setTime(12,0));config(['app.url'=>'https://www.solodiscos.cl']);
        DB::table('engagement_state')->where('id',1)->update(['started_at'=>'2026-11-27 10:00:00']);
        $store=$this->store();$offer=$this->offer($store);$other=$this->store(['url'=>'https://other.example']);$otherOffer=$this->offer($other);
        $this->metric($store,$offer,'product_view',120,'2026-11-28');$this->metric($store,$offer,'click',15,'2026-11-28');
        $this->metric($store,$offer,'album_view',99,'2026-11-28');$this->metric($store,$offer,'click',100,'2026-09-01');$this->metric($other,$otherOffer,'click',900,'2026-11-28');
        $notice=$this->limit($store);$data=$notice->snapshot;
        $this->assertSame(120,$data['views']);$this->assertSame(15,$data['clicks']);$this->assertSame('2026-11-27',$data['measured_from']);
        $this->assertSame($offer->title,$data['top_title']);$this->assertSame(1,$data['eligible_products']);$this->assertSame(0,$data['visible_products']);
        $this->metric($store,$offer,'click',20,'2026-11-29');$this->assertSame(15,$notice->fresh()->snapshot['clicks']);
        $html=(new StoreVisibilityChanged($notice))->render();$this->assertStringContainsString('50% de visibilidad',$html);
        $this->assertStringContainsString('¡Sus productos ya están generando interés!',$html);$this->assertStringContainsString('https://www.solodiscos.cl/tiendas/plan',$html);
        $this->assertStringContainsString('27/11/2026',$html);$this->assertStringContainsString('4%',$html);
    }
    public function test_zero_activity_uses_honest_copy_and_escapes_product_and_store_text():void {
        Queue::fake();$store=$this->store(['name'=>'<script>alert(1)</script>']);$notice=$this->limit($store,30);
        $html=(new StoreVisibilityChanged($notice))->render();$this->assertStringNotContainsString('¡Sus productos ya están generando interés!',$html);
        $this->assertStringContainsString('30% de visibilidad',$html);$this->assertStringNotContainsString('<script>alert(1)</script>',$html);
        $this->assertStringNotContainsString('su producto que generó más clics',$html);
    }
    public function test_worker_sends_once_and_ignores_duplicate_jobs_and_superseded_notices():void {
        Queue::fake();Mail::fake();$smtp=\Mockery::mock(PortalMail::class);$smtp->shouldReceive('configure')->once();
        $store=$this->store(['contact_email'=>'comercial@example.com']);$old=$this->limit($store);$notice=$this->limit($store,25);
        (new SendStoreVisibilityNotice($old->id))->handle($smtp);$this->assertSame('cancelled',$old->fresh()->status);
        $job=new SendStoreVisibilityNotice($notice->id);$job->handle($smtp);$job->handle($smtp);
        Mail::assertSent(StoreVisibilityChanged::class,1);Mail::assertSent(StoreVisibilityChanged::class,fn($mail)=>$mail->hasTo('comercial@example.com'));
        $this->assertSame('sent',$notice->fresh()->status);$this->assertSame(1,$notice->fresh()->attempts);$this->assertFalse(app(StoreVisibilityNotices::class)->retry($notice));
    }
    public function test_smtp_failure_is_recorded_without_undoing_the_limit_and_can_retry():void {
        Queue::fake();$store=$this->store(['contact_email'=>'comercial@example.com']);$notice=$this->limit($store);
        $smtp=\Mockery::mock(PortalMail::class);$smtp->shouldReceive('configure')->once()->andThrow(new \RuntimeException('secret SMTP credentials'));
        (new SendStoreVisibilityNotice($notice->id))->handle($smtp);
        $this->assertSame('failed',$notice->fresh()->status);$this->assertStringNotContainsString('secret',$notice->fresh()->last_error);
        $this->assertSame(50,$store->fresh()->visibilityPercent());$this->assertTrue(app(StoreVisibilityNotices::class)->retry($notice));
    }
    public function test_preview_and_retry_are_admin_only_and_bound_to_the_correct_store():void {
        Queue::fake();$store=$this->store();$notice=$this->limit($store);$url=route('admin.visibility.preview',[$store,$notice]);
        $this->get($url)->assertRedirect('/login');$this->post(route('admin.visibility.retry',[$store,$notice]))->assertRedirect('/login');
        $this->actingAs(User::factory()->create(),'web')->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private');
        $other=$this->store(['url'=>'https://other.example']);$this->get(route('admin.visibility.preview',[$other,$notice]))->assertNotFound();
        $this->get(route('stores.edit',$store))->assertOk()->assertSee('Avisos de visibilidad')->assertSee('falta correo');
    }
    public function test_program_link_returns_to_agreement_after_verified_login():void {
        $store=$this->store(['portal_limited'=>true]);$account=$this->account($store);
        $this->get(route('portal.plan'))->assertRedirect(route('portal.login'));
        $this->post(route('portal.login.submit'),['email'=>$account->email,'password'=>'Password12345'])->assertRedirect(route('portal.plan'));
        $this->get(route('portal.plan'))->assertOk();
    }
    public function test_admin_save_validates_contact_email_and_triggers_a_single_notice():void {
        Queue::fake();$store=$this->store();$client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);$this->app->instance(StoreClient::class,$client);
        $this->actingAs(User::factory()->create(),'web');$data=['name'=>$store->name,'url'=>$store->url,'platform'=>'woocommerce','currency'=>'MXN','default_condition'=>'unknown','interval_hours'=>48,'active'=>1,'portal_limited'=>1,'catalog_visibility_percent'=>50,'contact_email'=>'comercial@example.com'];
        $this->put(route('stores.update',$store),$data)->assertSessionHasNoErrors()->assertRedirect();
        $this->put(route('stores.update',$store),$data)->assertSessionHasNoErrors()->assertRedirect();$this->assertDatabaseCount('store_visibility_notices',1);
        $this->put(route('stores.update',$store),array_replace($data,['contact_email'=>'invalid']))->assertSessionHasErrors('contact_email');
    }
}
