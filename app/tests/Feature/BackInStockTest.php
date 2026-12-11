<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\{Album,Offer,Store,User,AvailabilityAlert,NewsletterSubscriber};
use App\Mail\AvailabilityMessage;
use App\Services\{PortalMail,AlbumUrl};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Mail,URL};
class BackInStockTest extends TestCase {
    use RefreshDatabase;
    private function offer(string $name='On Stage'):Offer {
        $s=Store::firstOrCreate(['url'=>'https://shop.example'],['name'=>'Shop','platform'=>'shopify','active'=>true]);
        $a=Album::create(['artist'=>'Rainbow','title'=>$name,'match_key'=>$name]);
        return Offer::create(['store_id'=>$s->id,'album_id'=>$a->id,'title'=>$name,'external_id'=>$name,'format'=>'vinyl','currency'=>'MXN','price'=>29990,'availability'=>'in_stock','checked_at'=>now(),'url'=>'https://shop.example/disc']);
    }
    private function alert(Offer $o,string $email='fan@example.com',bool $confirmed=true):AvailabilityAlert {
        return AvailabilityAlert::create(['album_id'=>$o->album_id,'format'=>'vinyl','email'=>$email,'email_hash'=>hash('sha256',$email),'consented_at'=>now(),'confirmed_at'=>$confirmed?now():null]);
    }
    private function ready():void {
        Mail::fake();$mail=\Mockery::mock(PortalMail::class);$mail->shouldReceive('configure')->andReturnNull();$mail->shouldReceive('ready')->andReturnTrue();$this->app->instance(PortalMail::class,$mail);
    }
    public function test_admin_tabs_only_default_to_confirmed_waiting_and_all_includes_returns_without_emails():void {
        Mail::fake();$o=$this->offer();$other=$this->offer('No recipients');$alert=$this->alert($o);
        DB::table('offer_events')->insert(['event_key'=>'return','offer_id'=>$other->id,'store_id'=>$other->store_id,'type'=>'restocked','occurred_at'=>now(),'previous_availability'=>'out_of_stock','availability'=>'in_stock','price'=>29990,'currency'=>'MXN']);
        $this->get(route('admin.back-in-stock'))->assertRedirect(route('login'));
        $this->post(route('admin.back-in-stock.send',[$o->album_id,'vinyl']))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.back-in-stock'))->assertOk()->assertSee('De Regreso')->assertSee('On Stage')->assertDontSee('No recipients')->assertHeader('Cache-Control','no-store, private');
        $this->get(route('admin.back-in-stock',['tab'=>'all']))->assertOk()->assertSee('No recipients')->assertSee('On Stage');
        $this->get(route('admin.back-in-stock.review',[$o->album_id,'vinyl']))->assertOk()->assertSee('fan@example.com')->assertSee('Enviar 1 recordatorios ahora');
        Mail::assertNothingSent();
        $alert->update(['notified_at'=>now()]);
        $this->get(route('admin.back-in-stock'))->assertDontSee('On Stage');
        $this->get(route('admin.back-in-stock',['tab'=>'all']))->assertSee('On Stage');
        $events=app(\Illuminate\Console\Scheduling\Schedule::class)->events();
        $this->assertFalse(collect($events)->contains(fn($event)=>str_contains($event->command??'','availability:send')));
    }
    public function test_manual_send_scopes_recipients_rechecks_stock_and_avoids_duplicate_sends():void {
        $this->ready();$o=$this->offer();$other=$this->offer('Other');$pending=$this->alert($o);$this->alert($other,'other@example.com');
        $this->alert($o,'unconfirmed@example.com',false);$cancel=$this->alert($o,'cancelled@example.com');$cancel->update(['cancelled_at'=>now()]);
        $this->actingAs(User::factory()->create());$url=route('admin.back-in-stock.send',[$o->album_id,'vinyl']);
        $o->update(['availability'=>'out_of_stock']);$this->post($url)->assertRedirect();Mail::assertNothingSent();
        $o->update(['availability'=>'in_stock']);$this->post($url)->assertRedirect()->assertSessionHas('status');$this->post($url)->assertRedirect();
        Mail::assertSentCount(1);Mail::assertSent(AvailabilityMessage::class,fn($m)=>!$m->confirmation&&$m->hasTo('fan@example.com'));
        $this->assertNotNull($pending->fresh()->notified_at);
    }
    public function test_newsletter_is_optional_and_only_activated_on_explicit_email_confirmation():void {
        $this->ready();$o=$this->offer();$o->update(['availability'=>'out_of_stock']);
        $url=route('availability.subscribe',[$o->album_id,'vinyl']);
        $this->get(AlbumUrl::route([$o->album,'vinyl']))->assertSee('name="newsletter" value="1"',false)->assertDontSee('name="newsletter" value="1" checked',false);
        $this->post($url,['email'=>'fan@example.com','privacy'=>1,'newsletter'=>1])->assertRedirect();
        $alert=AvailabilityAlert::firstOrFail();$this->assertDatabaseCount('newsletter_subscribers',0);
        Mail::assertSent(AvailabilityMessage::class,fn($m)=>str_contains($m->render(),'noticias y novedades'));
        $confirm=URL::temporarySignedRoute('availability.confirm',now()->addDays(2),['alert'=>$alert->id]);
        $this->get($confirm)->assertOk();$this->assertDatabaseCount('newsletter_subscribers',0);
        $this->post($confirm)->assertRedirect();$subscriber=NewsletterSubscriber::firstOrFail();$this->assertSame('fan@example.com',$subscriber->email);
        $subscriber->update(['unsubscribed_at'=>now()]);$this->post($confirm)->assertRedirect();$this->assertNotNull($subscriber->fresh()->unsubscribed_at);
        $this->post($url,['email'=>'other@example.com','privacy'=>1])->assertRedirect();$other=AvailabilityAlert::where('email_hash',hash('sha256','other@example.com'))->firstOrFail();
        $this->post(URL::temporarySignedRoute('availability.confirm',now()->addDays(2),['alert'=>$other->id]))->assertRedirect();
        $this->assertDatabaseCount('newsletter_subscribers',1);
    }
}
