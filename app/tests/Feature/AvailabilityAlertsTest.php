<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\{Album,Offer,Store,AvailabilityAlert};
use App\Mail\AvailabilityMessage;
use App\Services\{AlbumUrl,PortalMail};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Mail,URL};
class AvailabilityAlertsTest extends TestCase {
    use RefreshDatabase;
    private function offer(): Offer {
        $s=Store::create(['name'=>'Viniloteca','url'=>'https://shop.example','platform'=>'shopify','active'=>true]);
        $a=Album::create(['artist'=>'Rainbow','title'=>'On Stage','match_key'=>'rainbow-stage']);
        return Offer::create(['store_id'=>$s->id,'album_id'=>$a->id,'title'=>'On Stage','external_id'=>'one','format'=>'vinyl','currency'=>'MXN','price'=>29990,'availability'=>'out_of_stock','checked_at'=>now(),'url'=>'https://shop.example/one']);
    }
    private function ready():void {
        Mail::fake();$mail=\Mockery::mock(PortalMail::class);$mail->shouldReceive('configure')->andReturnNull();$mail->shouldReceive('ready')->andReturnTrue();$this->app->instance(PortalMail::class,$mail);
    }
    public function test_empty_album_has_horizontal_history_using_last_confirmed_stock_and_no_false_sale():void {
        $o=$this->offer();
        DB::table('offer_events')->insert(['event_key'=>'test','offer_id'=>$o->id,'store_id'=>$o->store_id,'type'=>'out_of_stock','occurred_at'=>now(),'previous_checked_at'=>now()->subDays(2),'previous_price'=>29990,'price'=>31990,'currency'=>'MXN','previous_availability'=>'in_stock','availability'=>'out_of_stock']);
        $r=$this->get(AlbumUrl::route([$o->album,'vinyl']))->assertOk()->assertSee('Antes disponible en estas tiendas')->assertSee('Viniloteca')->assertSee('$29,990.00')->assertDontSee('$31,990.00')->assertSee('Última vez disponible')->assertSee('Te avisamos por correo cuando esté nuevamente disponible.')->assertSee('Avísame cuando vuelva');
        $this->assertCount(1,$r->viewData('availabilityHistory'));
        $o->store->update(['active'=>false]);$this->get(AlbumUrl::route([$o->album,'vinyl']))->assertNotFound();
    }
    public function test_confirmation_then_restock_sends_one_notice_and_cancellation_is_signed():void {
        $this->ready();$o=$this->offer();
        $this->post(route('availability.subscribe',[$o->album_id,'vinyl']),['email'=>'Fan@example.com','privacy'=>1])->assertRedirect()->assertSessionHas('availability_status');
        $alert=AvailabilityAlert::firstOrFail();$this->assertNull($alert->confirmed_at);
        $this->assertNotSame('fan@example.com',DB::table('availability_alerts')->value('email'));
        Mail::assertSent(AvailabilityMessage::class,fn($m)=>$m->confirmation&&$m->hasTo('fan@example.com'));
        $this->artisan('availability:send')->assertExitCode(0);Mail::assertSentCount(1);
        $confirm=URL::temporarySignedRoute('availability.confirm',now()->addDays(2),['alert'=>$alert->id]);
        $this->get($confirm)->assertOk();$this->assertNull($alert->fresh()->confirmed_at);
        $this->post($confirm)->assertRedirect();$this->assertNotNull($alert->fresh()->confirmed_at);
        $this->artisan('availability:send')->assertExitCode(0);Mail::assertSentCount(1);
        $o->update(['availability'=>'in_stock']);
        $o->store->update(['portal_limited'=>true,'catalog_visibility_percent'=>0]);
        $this->artisan('availability:send')->assertExitCode(0);Mail::assertSentCount(1);
        $o->store->update(['portal_limited'=>false]);
        $this->artisan('availability:send')->assertExitCode(0);$this->artisan('availability:send')->assertExitCode(0);
        Mail::assertSentCount(2);$this->assertNotNull($alert->fresh()->notified_at);
        $this->assertStringContainsString('Ver disponibilidad',(new AvailabilityMessage($alert))->render());
        $this->get(route('availability.cancel',$alert))->assertForbidden();
        $cancel=URL::signedRoute('availability.cancel',['alert'=>$alert->id]);
        $this->get($cancel)->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow');$this->assertNull($alert->fresh()->cancelled_at);
        $this->post($cancel)->assertRedirect();$this->assertNotNull($alert->fresh()->cancelled_at);
    }
    public function test_consent_honeypot_and_format_are_required_and_smtp_failure_is_retryable():void {
        Mail::fake();$o=$this->offer();
        $this->post(route('availability.subscribe',[$o->album_id,'vinyl']),['email'=>'bad','privacy'=>0,'website'=>'spam'])->assertSessionHasErrors(['email','privacy','website']);
        $this->assertDatabaseCount('availability_alerts',0);
        $this->post(route('availability.subscribe',[$o->album_id,'cd']),['email'=>'fan@example.com','privacy'=>1])->assertNotFound();
        $mail=\Mockery::mock(PortalMail::class);$mail->shouldReceive('configure')->andThrow(new \RuntimeException('secret'));$this->app->instance(PortalMail::class,$mail);
        $this->post(route('availability.subscribe',[$o->album_id,'vinyl']),['email'=>'fan@example.com','privacy'=>1])->assertSessionHasErrors('availability')->assertSessionMissing('availability_status');
        $this->assertNull(AvailabilityAlert::first()->confirmed_at);Mail::assertNothingSent();
    }
    public function test_notice_waits_for_matching_format_and_remains_pending_after_mail_failure():void {
        $this->ready();$o=$this->offer();$o->update(['availability'=>'in_stock']);
        $alert=AvailabilityAlert::create(['album_id'=>$o->album_id,'format'=>'cd','email'=>'fan@example.com','email_hash'=>hash('sha256','fan@example.com'),'consented_at'=>now(),'confirmed_at'=>now()]);
        $this->artisan('availability:send')->assertExitCode(0);Mail::assertNothingSent();
        $alert->update(['format'=>'vinyl']);
        Mail::shouldReceive('mailer')->with('store_portal')->andThrow(new \RuntimeException('SMTP error'));
        $this->artisan('availability:send')->assertExitCode(1);
        $this->assertNull($alert->fresh()->notified_at);
    }
}
