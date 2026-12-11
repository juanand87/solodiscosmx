<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,URL};
use App\Models\{Album,Offer,Store,CommunityFeedback,NewsletterSubscriber,User};
class CommunityFeedbackTest extends TestCase {
    use RefreshDatabase;
    private function opinion(array $overrides=[]):array{return array_merge(['rating'=>4,'comment'=>'Me ayuda a comparar discos.'],$overrides);}
    public function test_invitation_is_available_on_public_catalogue_pages_but_not_login():void{
        $store=Store::create(['name'=>'Shop','url'=>'https://shop.example','platform'=>'shopify','currency'=>'MXN','active'=>true]);
        $album=Album::create(['match_key'=>hash('sha256','feedback-disc'),'artist'=>'Soda Stereo','title'=>'Canción Animal']);
        Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>'feedback-disc','title'=>'Soda Stereo - Canción Animal','format'=>'vinyl','condition'=>'new','price'=>25500,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>'https://shop.example/disc']);
        $this->get(\App\Services\AlbumUrl::route([$album,'vinyl']))->assertOk()->assertSee('id="feedback-dialog"',false)->assertSee('Enviar y ver producto')->assertSee('No opinar y ver producto')->assertSee('data-share-instagram',false)->assertSee('https://wa.me/?text=',false)->assertSee('https://www.facebook.com/sharer/sharer.php?u=',false)->assertSee('data-mobile-share',false)->assertDontSee('data-feedback-share',false);
        $this->get('/')->assertOk()->assertSee('id="feedback-dialog"',false)->assertSee(route('feedback.index'));
        $this->get('/login')->assertOk()->assertDontSee('id="feedback-dialog"',false)->assertDontSee('data-mobile-share',false);
    }
    public function test_opinion_does_not_subscribe_without_explicit_opt_in():void{
        $this->postJson(route('feedback.submit'),$this->opinion(['email'=>'private@example.com']))->assertOk()->assertCookie('sd_feedback_done');
        $this->assertDatabaseCount('community_feedback',1);$this->assertDatabaseCount('newsletter_subscribers',0);
        $this->assertSame('pending',CommunityFeedback::first()->status);
        $this->get('/opiniones')->assertOk()->assertDontSee('Me ayuda a comparar discos.')->assertDontSee('private@example.com');
    }
    public function test_explicit_subscription_is_encrypted_and_can_be_submitted_without_opinion():void{
        $this->postJson(route('feedback.submit'),['subscription_only'=>1,'subscribe'=>1,'email'=>'Listener@Example.com'])->assertOk();
        $this->assertDatabaseCount('community_feedback',0);$this->assertDatabaseCount('newsletter_subscribers',1);
        $subscriber=NewsletterSubscriber::first();$this->assertSame('listener@example.com',$subscriber->email);$this->assertNotNull($subscriber->consented_at);
        $this->assertNotSame($subscriber->email,DB::table('newsletter_subscribers')->value('email'));
        $this->postJson(route('feedback.submit'),['subscription_only'=>1,'subscribe'=>1,'email'=>'listener@example.com'])->assertOk();
        $this->assertDatabaseCount('newsletter_subscribers',1);
    }
    public function test_validation_and_declining_do_not_save_partial_data():void{
        $this->postJson(route('feedback.submit'),$this->opinion(['rating'=>6,'subscribe'=>1]))->assertUnprocessable()->assertJsonValidationErrors(['rating','email']);
        $this->postJson(route('feedback.submit'),$this->opinion(['website'=>'spam']))->assertUnprocessable()->assertJsonValidationErrors(['website']);
        $this->postJson(route('feedback.submit'),['subscription_only'=>1,'subscribe'=>0,'email'=>'a@example.com'])->assertUnprocessable();
        $this->postJson(route('feedback.dismiss'))->assertOk()->assertCookie('sd_feedback_done');
        $this->assertDatabaseCount('newsletter_subscribers',0);$this->assertDatabaseCount('community_feedback',0);
        $this->withCookie('sd_feedback_done','1')->get(route('feedback.invitation'))->assertJsonPath('eligible',false);
    }
    public function test_staff_are_not_invited_and_only_moderated_comments_are_public():void{
        $this->postJson(route('feedback.submit'),$this->opinion(['comment'=>'<script>alert(1)</script> Excelente buscador']))->assertOk();
        $feedback=CommunityFeedback::first();
        $this->get(route('admin.feedback'))->assertRedirect('/login');
        $this->put(route('feedback.moderate',$feedback),['status'=>'approved'])->assertRedirect('/login');
        $admin=User::factory()->create();$this->actingAs($admin);
        $this->getJson(route('feedback.invitation'))->assertJsonPath('eligible',false);
        $this->put(route('feedback.moderate',$feedback),['status'=>'approved'])->assertRedirect();
        $this->get('/opiniones')->assertOk()->assertSee('&lt;script&gt;',false)->assertDontSee('<script>alert(1)</script>',false);
        $this->put(route('feedback.moderate',$feedback),['status'=>'hidden'])->assertRedirect();
        $this->get('/opiniones')->assertDontSee('Excelente buscador');
    }
    public function test_subscribers_are_private_export_only_active_and_signed_unsubscribe_requires_post():void{
        $active=NewsletterSubscriber::create(['email_hash'=>hash('sha256','a@example.com'),'email'=>'a@example.com','consented_at'=>now(),'consent_version'=>'2026-11-28']);
        $inactive=NewsletterSubscriber::create(['email_hash'=>hash('sha256','b@example.com'),'email'=>'b@example.com','consented_at'=>now(),'consent_version'=>'2026-11-28','unsubscribed_at'=>now()]);
        $this->get(route('admin.subscribers'))->assertRedirect('/login');$this->get(route('admin.subscribers.export'))->assertRedirect('/login');
        $this->get('/novedades/baja/'.$active->id)->assertForbidden();
        $url=URL::signedRoute('newsletter.unsubscribe',$active);
        $this->get($url)->assertOk()->assertDontSee('a@example.com');$this->assertNull($active->fresh()->unsubscribed_at);
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.subscribers'))->assertOk()->assertSee('a@example.com')->assertDontSee('b@example.com');
        $this->get(route('admin.subscribers',['status'=>'inactive']))->assertOk()->assertSee('b@example.com')->assertDontSee('a@example.com');
        $response=$this->get(route('admin.subscribers.export'))->assertOk();$csv=$response->streamedContent();$this->assertStringContainsString('a@example.com',$csv);$this->assertStringNotContainsString('b@example.com',$csv);
        $this->post($url)->assertRedirect();$this->assertNotNull($active->fresh()->unsubscribed_at);
    }
}
