<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\{Store,StoreAccount,Offer,Album,User,PartnerAgreementSignature};
use App\Services\{StoreClient,StorePartnerAccess};
class StorePartnerAccessTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        config(['store-portal.show_agreement' => true]);
    }
    private function account(string $host='partner.example'): StoreAccount {
        $store=Store::create(['name'=>$host,'url'=>'https://'.$host,'platform'=>'woocommerce','active'=>true,'currency'=>'MXN','default_condition'=>'unknown','interval_hours'=>48]);
        $account=new StoreAccount(['name'=>'Manager','email'=>'manager@'.$host,'password'=>'ExamplePassword123']);$account->store_id=$store->id;$account->email_verified_at=now();$account->save();return $account;
    }
    private function offers(Store $store,int $count=10): array {
        $offers=[];
        for($i=0;$i<$count;$i++){$album=Album::create(['artist'=>'Artist','title'=>'Album '.$store->id.' '.$i,'match_key'=>'states-'.$store->id.'-'.$i]);$offers[]=Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>'disc-'.$i,'title'=>$album->title,'price'=>20000,'currency'=>'MXN','format'=>'cd','condition'=>'new','availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/disc/'.$i]);}
        return $offers;
    }
    private function signingData(StoreAccount $account): array {
        $response=$this->actingAs($account,'store')->get(route('portal.plan'))->assertOk();
        return ['nonce'=>$response->viewData('nonce'),'business_name'=>'Tienda de discos','business_rut'=>'76.879.846-K','representative_name'=>'Juan Representante','representative_rut'=>'12.345.678-5','authority'=>1,'acceptance'=>1,'password'=>'ExamplePassword123'];
    }
    public function test_admin_can_manage_association_when_portal_agreements_are_hidden():void {
        config(['store-portal.show_agreement'=>false]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->andReturn([]);$this->app->instance(StoreClient::class,$client);
        $account=$this->account();$store=$account->store;
        $this->actingAs(User::factory()->create(),'web');
        $this->get(route('stores.edit',$store))->assertOk()->assertSee('Acuerdo comercial activo')->assertSee('name="commercial_agreement_active"',false)->assertSee('Referencia del documento firmado')->assertSee('Fecha de firma')->assertDontSee('Comisión propuesta:');
        $data=['name'=>$store->name,'url'=>$store->url,'platform'=>'woocommerce','active'=>1,'currency'=>'MXN','default_condition'=>'unknown','interval_hours'=>48,'portal_limited'=>1,'catalog_visibility_percent'=>25,'commercial_agreement_active'=>1,'commercial_agreement_reference'=>'Acuerdo externo 2026','commercial_agreement_signed_at'=>now()->toDateString()];
        $this->put(route('stores.update',$store),$data)->assertRedirect(route('admin'))->assertSessionHasNoErrors();
        $this->assertTrue($store->fresh()->isAssociated());$this->assertSame(100,$store->fresh()->visibilityPercent());
        DB::table('store_integrations')->insert(['store_id'=>$store->id,'domain'=>'partner.example','token_hash'=>str_repeat('a',64),'created_at'=>now(),'updated_at'=>now()]);
        $this->put(route('stores.update',$store),array_replace($data,['commercial_agreement_active'=>0]))->assertRedirect(route('admin'))->assertSessionHasNoErrors();
        $this->assertTrue($store->fresh()->isLimited());$this->assertSame(25,$store->fresh()->visibilityPercent());
        $this->assertNull(DB::table('store_integrations')->where('store_id',$store->id)->value('token_hash'));
        $this->assertFalse(config('store-portal.show_agreement'));
    }
    public function test_association_requires_real_agreement_details_with_spanish_errors():void {
        config(['store-portal.show_agreement'=>false]);
        $store=$this->account()->store;$this->actingAs(User::factory()->create(),'web');
        $data=['name'=>$store->name,'url'=>$store->url,'platform'=>'woocommerce','currency'=>'MXN','default_condition'=>'unknown','interval_hours'=>48,'commercial_agreement_active'=>1];
        $this->put(route('stores.update',$store),$data)->assertSessionHasErrors([
            'commercial_agreement_reference'=>'Indica la referencia del documento firmado para activar el acuerdo comercial.',
            'commercial_agreement_signed_at'=>'Indica la fecha de firma para activar el acuerdo comercial.',
        ]);
        $this->assertFalse($store->fresh()->isAssociated());
        $this->put(route('stores.update',$store),$data+['commercial_agreement_reference'=>'Documento externo','commercial_agreement_signed_at'=>now()->addDay()->toDateString()])
            ->assertSessionHasErrors(['commercial_agreement_signed_at'=>'La fecha de firma no puede ser posterior a hoy.']);
    }
    public function test_three_states_enforce_navigation_and_direct_routes_without_plugin_dependency(): void {
        $account=$this->account();$store=$account->store;$this->actingAs($account,'store');
        $this->get(route('portal.dashboard'))->assertOk()->assertDontSee('Plan y acuerdo')->assertDontSee('>Solicitudes<',false)->assertDontSee('>Integración<',false);
        $this->get(route('portal.prices'))->assertOk()->assertSee('Tienda libre');
        $this->get(route('portal.plan'))->assertNotFound();$this->get(route('portal.corrections'))->assertNotFound();$this->post(route('portal.integration.rotate'))->assertForbidden();
        $store->update(['portal_limited'=>true,'catalog_visibility_percent'=>40]);
        $this->get(route('portal.dashboard'))->assertOk()->assertSee('Visibilidad: 40%')->assertSee('Plan y acuerdo')->assertSee('>Solicitudes<',false)->assertDontSee('>Integración<',false);
        $this->get(route('portal.corrections'))->assertOk()->assertSee('Solicitudes para tiendas asociadas');
        $this->get(route('portal.integration'))->assertForbidden();$this->post(route('portal.correction.submit',999),['message'=>'Forged'])->assertForbidden();
        $store->update(['commercial_agreement_active'=>true]);
        $this->get(route('portal.dashboard'))->assertOk()->assertSee('>Integración<',false)->assertDontSee('Tienda limitada');
        $this->get(route('portal.prices'))->assertOk()->assertSee('Tienda asociada');$this->get(route('portal.corrections'))->assertOk();$this->get(route('portal.integration'))->assertOk();
        $this->assertTrue(app(StorePartnerAccess::class)->status($store->fresh())['full_access']);
        foreach([['commercial_agreement_active'=>false,'portal_limited'=>false],['portal_limited'=>true],['commercial_agreement_active'=>true]] as $state){$store->update($state);$this->get(route('portal.statistics'))->assertOk();}
    }
    public function test_random_five_are_per_visit_and_filters_or_pages_never_expand_the_selection(): void {
        $account=$this->account();$store=$account->store;$offers=$this->offers($store,33);$other=$this->account('competitor.example')->store;
        foreach($offers as $i=>$offer)Offer::create(['store_id'=>$other->id,'album_id'=>$offer->album_id,'external_id'=>'other-'.$i,'title'=>$offer->title,'price'=>19000,'currency'=>'MXN','format'=>'cd','condition'=>'new','availability'=>'in_stock','checked_at'=>now(),'url'=>$other->url.'/disc/'.$i]);
        $this->actingAs($account,'store');$this->assertSame(33,$this->get(route('portal.prices'))->viewData('products')->total());
        $store->update(['portal_limited'=>true]);$first=$this->get(route('portal.prices'))->assertOk();$ids=$first->viewData('products')->pluck('album_id')->all();$visit=$first->viewData('visit');$this->assertCount(5,$ids);
        foreach([['page'=>99],['format'=>'cd'],['condition'=>'new'],['visit'=>'forged','full_access'=>1]] as $filters){$again=$this->get(route('portal.prices',$filters))->assertOk();$this->assertSame($ids,$again->viewData('products')->pluck('album_id')->all());$this->assertSame($visit,$again->viewData('visit'));}
        $this->get(route('portal.prices',['format'=>'vinyl']))->assertViewHas('products',fn($p)=>$p->isEmpty());
        $new=$this->get(route('portal.prices'))->assertOk();$this->assertNotSame($visit,$new->viewData('visit'));$this->assertCount(5,$new->viewData('products'));
        $store->update(['commercial_agreement_active'=>true]);$first=$this->get(route('portal.prices'))->assertViewHas('products',fn($p)=>$p->total()===33&&$p->count()===25);$this->get(route('portal.prices',['page'=>2]))->assertViewHas('products',fn($p)=>$p->count()===8);
    }
    public function test_visibility_is_exact_stable_public_and_does_not_destroy_private_catalogue(): void {
        $account=$this->account();$store=$account->store;$offers=$this->offers($store,11);$store->update(['portal_limited'=>true,'catalog_visibility_percent'=>50]);
        $visible=Offer::available()->where('store_id',$store->id)->pluck('id')->all();$this->assertCount(5,$visible);$this->assertSame(array_map(fn($o)=>$o->id,array_slice($offers,0,5)),$visible);
        $hidden=$offers[10];$this->assertFalse($hidden->fresh()->isPublished());$this->get(\App\Services\AlbumUrl::route([$hidden->album_id,'cd']))->assertNotFound();$this->get(route('offers.visit',$hidden))->assertNotFound();$this->get(route('discounts.history',$hidden))->assertNotFound();
        $this->get(route('catalog',['q'=>$hidden->album->title]))->assertViewHas('publications',fn($p)=>$p->total()===0);
        $this->get(route('sitemap.albums',1))->assertDontSee(\App\Services\AlbumUrl::route([$hidden->album_id,'cd']));
        $this->actingAs($account,'store')->get(route('portal.catalog'))->assertOk()->assertSee('11 publicaciones')->assertSee('Visibilidad limitada')->assertSee($hidden->title);
        $this->get(route('portal.dashboard'))->assertViewHas('counts',fn($c)=>$c['total']===11&&$c['published']===5);
        $store->update(['catalog_visibility_percent'=>80]);$this->assertSame($visible,array_slice(Offer::available()->where('store_id',$store->id)->pluck('id')->all(),0,5));$this->assertSame(8,Offer::available()->where('store_id',$store->id)->count());
        $store->update(['catalog_visibility_percent'=>0]);$this->assertSame(0,Offer::available()->where('store_id',$store->id)->count());$this->assertSame(11,$store->offers()->count());
        $store->update(['commercial_agreement_active'=>true]);$this->assertSame(11,Offer::available()->where('store_id',$store->id)->count());
        $store->update(['commercial_agreement_active'=>false,'portal_limited'=>false]);$this->assertSame(11,Offer::available()->where('store_id',$store->id)->count());
    }
    public function test_administrator_controls_percentage_and_store_cannot_forge_it(): void {
        $account=$this->account();$store=$account->store;$payload=['name'=>$store->name,'url'=>$store->url,'platform'=>'woocommerce','currency'=>'MXN','default_condition'=>'unknown','interval_hours'=>48,'active'=>1,'portal_limited'=>1,'catalog_visibility_percent'=>37];
        $this->actingAs($account,'store')->put(route('stores.update',$store),$payload)->assertRedirect(route('login'));$this->assertFalse($store->fresh()->isLimited());
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);$this->app->instance(StoreClient::class,$client);
        $this->actingAs(User::factory()->create(),'web')->get(route('stores.edit',$store))->assertOk()->assertSee('Limitar tienda');
        $this->put(route('stores.update',$store),$payload)->assertSessionHasNoErrors();$this->assertTrue($store->fresh()->isLimited());$this->assertSame(37,$store->fresh()->visibilityPercent());
        foreach([-1,101,50.5] as $percent)$this->put(route('stores.update',$store),array_replace($payload,['catalog_visibility_percent'=>$percent]))->assertSessionHasErrors('catalog_visibility_percent');
        $this->assertSame(37,$store->fresh()->visibilityPercent());
        $payload+=['commercial_agreement_active'=>1,'commercial_agreement_reference'=>'Documento externo','commercial_agreement_signed_at'=>now()->toDateString()];
        $this->put(route('stores.update',$store),$payload)->assertSessionHasNoErrors();$this->assertTrue($store->fresh()->isAssociated());$this->assertSame(100,$store->fresh()->visibilityPercent());
    }
    public function test_signature_activates_automatically_and_keeps_immutable_scoped_receipt(): void {
        $account=$this->account();$store=$account->store;$offers=$this->offers($store);$store->update(['portal_limited'=>true,'catalog_visibility_percent'=>20]);
        $data=$this->signingData($account);$this->assertSame(2,Offer::available()->where('store_id',$store->id)->count());
        $this->post(route('portal.plan.sign'),$data+['store_id'=>999,'commercial_agreement_active'=>0])->assertRedirect(route('portal.plan'))->assertSessionHasNoErrors();
        $this->assertTrue($store->fresh()->isAssociated());$this->assertSame(10,Offer::available()->where('store_id',$store->id)->count());$this->assertDatabaseCount('partner_agreement_signatures',1);
        $signature=PartnerAgreementSignature::first();$this->assertSame($store->id,$signature->store_id);$this->assertSame($account->id,$signature->store_account_id);
        $this->assertStringNotContainsString('ExamplePassword123',json_encode($signature->toArray()));
        $this->post(route('portal.plan.sign'),$data)->assertRedirect();$this->assertDatabaseCount('partner_agreement_signatures',1);
        $original=$signature->agreement_snapshot;config(['partner-plan.version'=>'future-version']);
        $this->get(route('portal.plan.receipt',$signature->id))->assertOk()->assertSee($signature->version)->assertDontSee('future-version')->assertSee('Juan Representante');
        $this->get(route('portal.plan.receipt',[$signature->id,'download'=>1]))->assertOk()->assertHeader('Content-Disposition','attachment; filename="acuerdo-solodiscos-'.$signature->id.'.html"');
        $this->assertEquals($original,$signature->fresh()->agreement_snapshot);
        $this->delete(route('portal.integration.revoke'))->assertRedirect();$this->assertTrue($store->fresh()->isAssociated());
        $this->post(route('portal.plan.terminate'),['confirm_termination'=>1])->assertRedirect();$this->assertTrue($store->fresh()->isLimited());$this->assertSame(20,$store->fresh()->visibilityPercent());$this->assertDatabaseCount('partner_agreement_signatures',1);
        $other=$this->account('other.example');$other->store->update(['portal_limited'=>true]);$this->actingAs($other,'store')->get(route('portal.plan.receipt',$signature->id))->assertNotFound();
        $this->actingAs(User::factory()->create(),'web')->get(route('admin.partner.receipt',[$store->id,$signature->id]))->assertOk();$this->get(route('admin.partner.receipt',[$other->store_id,$signature->id]))->assertNotFound();
    }
    public function test_signature_needs_password_consents_ruts_current_version_and_verified_account(): void {
        $account=$this->account();$store=$account->store;$store->update(['portal_limited'=>true]);$data=$this->signingData($account);
        $this->post(route('portal.plan.sign'),array_replace($data,['password'=>'wrong','acceptance'=>0,'authority'=>0,'representative_rut'=>'12.345.678-0']))->assertSessionHasErrors(['password','acceptance','authority','representative_rut']);
        $this->assertArrayNotHasKey('password',session()->getOldInput());$this->assertFalse($store->fresh()->isAssociated());
        config(['partner-plan.version'=>'changed-after-reading']);$this->post(route('portal.plan.sign'),$data)->assertSessionHasErrors('nonce');
        $data=$this->signingData($account);$this->travel(31)->minutes();$this->post(route('portal.plan.sign'),$data)->assertSessionHasErrors('nonce');$this->travelBack();
        $account->forceFill(['email_verified_at'=>null])->save();$this->actingAs($account,'store')->post(route('portal.plan.sign'),$data)->assertRedirect(route('portal.verification'));
        $this->assertDatabaseCount('partner_agreement_signatures',0);
    }
    public function test_integration_api_rejects_a_current_token_after_membership_is_removed(): void {
        $account=$this->account();$store=$account->store;$store->update(['commercial_agreement_active'=>true]);$this->actingAs($account,'store')->post(route('portal.integration.rotate'))->assertRedirect();$token=session('integration_token');
        $this->withToken($token)->getJson('/api/v1/woocommerce/dashboard')->assertOk();$store->update(['commercial_agreement_active'=>false,'portal_limited'=>true]);
        $this->withToken($token)->getJson('/api/v1/woocommerce/dashboard')->assertForbidden();
        $this->assertFalse(app(StorePartnerAccess::class)->status($store->fresh())['full_access']);
    }
}
