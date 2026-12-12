<?php

namespace Tests\Feature;

use App\Models\{Album,Offer,Store};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPoliciesTest extends TestCase {
    use RefreshDatabase;

    public function test_missing_policy_configuration_does_not_break_the_public_site(): void {
        config(['policies.pages'=>null]);
        $this->get('/')->assertOk()->assertSee('SoloDiscos no vende los discos ni recibe el pago de tus compras.');
        $this->get('/login')->assertOk();
        $this->get('/politicas/compras')->assertNotFound();
    }
    public function test_tag_manager_is_initialized_once_on_public_pages_and_absent_from_login(): void {
        $html=$this->get('/')->assertOk()->getContent();
        $this->assertSame(1,substr_count($html,"'dataLayer','GTM-PCXC77FS'"));
        $this->assertSame(1,substr_count($html,'ns.html?id=GTM-PCXC77FS'));
        $this->assertStringContainsString("event:'gtm.js'",$html);
        $this->get('/login')->assertOk()->assertDontSee('GTM-PCXC77FS');
        $this->get(route('portal.login'))->assertOk()->assertDontSee('GTM-PCXC77FS');
        $this->get(route('policies.show','privacidad'))->assertOk()->assertSee('Google Tag Manager');
    }

    public function test_policies_are_public_and_linked_from_the_footer(): void {
        foreach(config('policies.pages') as $slug=>$policy){
            $response=$this->get(route('policies.show',$slug))->assertOk()->assertSee($policy['title'])->assertSee('SoloDiscos.com.mx');
            foreach(array_keys(config('policies.pages')) as $linked)$response->assertSee(route('policies.show',$linked));
            $response->assertSee('aria-current="page"',false)->assertDontSee('href="mailto:',false);
        }
        $this->get('/politicas/inexistente')->assertNotFound();
        $this->get('/politicas/../.env')->assertNotFound();
        $this->get('/')->assertOk()->assertSee(route('policies.show','compras'))->assertSee('SoloDiscos no vende los discos ni recibe el pago de tus compras.')->assertSee('tiendas de México')->assertDontSee('tiendas de Chile');
    }

    public function test_purchase_notice_is_visible_on_album_and_price_comparisons(): void {
        $album=Album::create(['match_key'=>hash('sha256','policy-album'),'artist'=>'Artist','title'=>'Album']);
        foreach([10000,12000] as $i=>$price){
            $store=Store::create(['name'=>'Store '.$i,'url'=>'https://shop'.$i.'.example','platform'=>'shopify','currency'=>'MXN','active'=>true]);
            $offer=Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>'1','title'=>'Artist - Album','format'=>'cd','condition'=>'new','currency'=>'MXN','price'=>$price,'availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/disc']);
        }
        foreach([\App\Services\AlbumUrl::route([$album,'cd']),route('rankings.sample',[$store,'new'])] as $url){
            $this->get($url)->assertOk()->assertSee('Comparas aquí. Compras en cada tienda.')->assertSee('SoloDiscos no vende los discos ni recibe el pago de tus compras.')->assertSee(route('policies.show','compras'));
        }
    }
    public function test_privacy_is_for_catalogue_visitors_and_business_data_is_in_store_information(): void {
        $privacy=config('policies.pages.privacidad');$text=mb_strtolower(json_encode($privacy,JSON_UNESCAPED_UNICODE));
        foreach(['tienda','representante','contrato','acuerdo','claveúnica','woocommerce','plugin'] as $term)$this->assertStringNotContainsString($term,$text);
        foreach(['cookies','navegador','estadísticas','contacto@solodiscos.cl'] as $term)$this->assertStringContainsString($term,$text);
        $this->get(route('policies.show','privacidad'))->assertOk()->assertSee(route('contact'))->assertSee('Tus opciones de privacidad');
        $this->get(route('policies.show','tiendas'))->assertOk()->assertDontSee('Datos del portal y del programa')->assertDontSee('Integración y finalidad de los datos')->assertSee('Correcciones desde el portal de tiendas')->assertSee(route('contact'));
    }
    public function test_public_policies_have_no_editorial_placeholders_and_link_real_contact_channel(): void {
        $text=mb_strtolower(json_encode(config('policies.pages'),JSON_UNESCAPED_UNICODE));
        foreach(['pendientes?','por completar','por definir','borrador','todavía','provisional'] as $term)$this->assertDoesNotMatchRegularExpression('/\b'.$term.'\b/u',$text);
        foreach(['privacidad','seguridad','tiendas'] as $slug)$this->get(route('policies.show',$slug))->assertOk()->assertSee(route('contact'))->assertSee('contacto@solodiscos.cl');
    }
}
