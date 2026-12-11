<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use App\Models\{AiChatSetting,Album,Offer,Store,User};
use App\Services\AiDiscSearch;
class AiChatTest extends TestCase {
    use RefreshDatabase;
    private string $key='sk-test-PRIVATE-123456789000';
    protected function setUp():void {parent::setUp();Http::preventStrayRequests();}
    private function enable(array $extra=[]):AiChatSetting {return AiChatSetting::create($extra+['id'=>1,'enabled'=>true,'api_key'=>$this->key,'monthly_budget_cents'=>1000,'daily_limit'=>100]);}
    private function intent(array $extra=[]):array {return $extra+['artist'=>'Soda Stereo','album'=>'Canción Animal','format'=>'vinyl','condition'=>'new','max_price'=>null,'store'=>null];}
    private function answer(array $intent):array {return ['status'=>'completed','usage'=>['input_tokens'=>1000,'output_tokens'=>100],'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($intent)]]]]];}
    private function fake(array $extra=[]):void {Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();Http::fake(['api.openai.com/*'=>Http::response($this->answer($this->intent($extra)))]);}
    private function product(int $price,array $storeExtra=[],array $offerExtra=[],?Store $store=null):Offer {
        $store??=Store::create($storeExtra+['name'=>'Tienda '.uniqid(),'url'=>'https://'.uniqid().'.example','platform'=>'woocommerce','active'=>true]);
        $album=Album::firstOrCreate(['match_key'=>'soda-animal'],['artist'=>'Soda Stereo','title'=>'Canción Animal']);
        return Offer::create($offerExtra+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>'Soda Stereo Canción Animal','format'=>'vinyl','condition'=>'new','price'=>$price,'currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/disc','image'=>$store->url.'/cover.jpg']);
    }
    public function test_real_catalogue_results_include_ties_distinct_stores_and_correct_differences():void {
        $this->enable();$one=$this->product(10000);$this->product(10500,[],[],$one->store);$this->product(10000);$this->product(15000);$this->product(15000);$this->product(20000);
        $this->product(100,['portal_limited'=>true,'catalog_visibility_percent'=>0]);$this->product(100,['active'=>false]);$this->product(100,[],['availability'=>'out_of_stock']);$this->product(100,[],['currency'=>'USD']);$this->product(100,[],['checked_at'=>now()->subDays(8)]);$this->product(100,[],['condition'=>'used']);$this->product(100,[],['format'=>'cd']);
        $this->fake();$response=$this->postJson('/asistente/buscar',['message'=>'Busco Canción Animal en vinilo nuevo'])->assertOk()->assertJsonCount(1,'results')->assertJsonPath('results.0.stores_total',5)->assertJsonCount(4,'results.0.offers');
        $offers=$response->json('results.0.offers');$this->assertSame([10000,10000,15000,15000],array_column($offers,'price'));$this->assertSame([0,0,5000,5000],array_column($offers,'difference'));$this->assertSame([true,true,false,false],array_column($offers,'best'));$this->assertCount(4,array_unique(array_column($offers,'url')));
        $response->assertDontSee($this->key);$this->assertSame(1,DB::table('ai_chat_usage')->value('requests'));$this->assertSame(1200,(int)DB::table('ai_chat_usage')->value('cost_micro'));
        Http::assertSent(fn($r)=>$r->url()==='https://api.openai.com/v1/responses'&&$r['model']==='gpt-5.4-mini'&&$r['store']===false&&$r['max_output_tokens']===400&&$r['text']['format']['strict']===true&&!str_contains($r->body(),'https://shop.example'));
    }
    public function test_format_condition_budget_store_filters_and_followup_context():void {
        $this->enable();$own=$this->product(12000,['name'=>'Viniloteca'],['format'=>'cd','condition'=>'used']);$this->product(18000,[],['format'=>'cd','condition'=>'used']);$this->fake(['format'=>'cd','condition'=>'used','max_price'=>13000,'store'=>'Viniloteca']);
        $first=$this->postJson('/asistente/buscar',['message'=>'CD usado de Canción Animal en Viniloteca hasta 13 mil'])->assertOk()->assertJsonPath('results.0.offers.0.price',12000)->assertJsonPath('results.0.offers.0.condition','Usado')->assertJsonPath('results.0.stores_total',1);
        $this->postJson('/asistente/buscar',['message'=>'¿Y en vinilo?'])->assertOk();
        $requests=Http::recorded();$payload=json_decode($requests[1][0]['input'],true);$this->assertSame('cd',$payload['previous_filters']['format']);$this->assertSame('Viniloteca',$payload['previous_filters']['store']);
        $this->postJson('/asistente/buscar',['message'=>'Queen','reset'=>true])->assertOk();$requests=Http::recorded();$this->assertSame([],json_decode($requests[2][0]['input'],true)['previous_filters']);
    }
    public function test_limits_stop_api_calls_and_failures_keep_a_conservative_reservation():void {
        $settings=$this->enable(['daily_limit'=>1]);Http::fake(['api.openai.com/*'=>Http::response(['error'=>['message'=>'PRIVATE-PROVIDER-DETAIL']],500)]);
        $this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertDontSee('PRIVATE-PROVIDER-DETAIL')->assertDontSee($this->key);
        $this->assertSame(20000,(int)DB::table('ai_chat_usage')->value('cost_micro'));
        $this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertJsonFragment(['message'=>'El asistente alcanzó su límite de consultas. Puedes seguir buscando en el catálogo.']);Http::assertSentCount(1);
        $settings->update(['daily_limit'=>100]);DB::table('ai_chat_usage')->update(['cost_micro'=>9990000]);$this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503);Http::assertSentCount(1);
    }
    public function test_disabled_invalid_and_incomplete_responses_do_not_fabricate_products():void {
        $this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503);Http::assertNothingSent();
        $this->enable();$this->postJson('/asistente/buscar',['message'=>str_repeat('a',601)])->assertUnprocessable();Http::assertNothingSent();
        Http::fake(['api.openai.com/*'=>Http::response(['status'=>'incomplete','output'=>[]])]);$this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertJsonMissingPath('results');
        Http::fake(['api.openai.com/*'=>Http::response($this->answer($this->intent(['format'=>'dvd'])))]);$this->postJson('/asistente/buscar',['message'=>'Queen'])->assertStatus(503)->assertJsonMissingPath('results');
    }
    public function test_non_search_and_no_match_respond_without_fake_prices():void {
        $this->enable();$this->fake(['artist'=>null,'album'=>null]);$this->postJson('/asistente/buscar',['message'=>'Hola'])->assertOk()->assertJsonCount(0,'results')->assertJsonFragment(['message'=>'¡Hola! Cuéntame qué artista o álbum buscas. También puedes decirme si prefieres CD o vinilo.']);
        $this->fake();$this->postJson('/asistente/buscar',['message'=>'Soda Stereo'])->assertOk()->assertJsonCount(0,'results');
    }
    public function test_settings_require_admin_encrypt_the_key_and_never_echo_or_flash_it():void {
        $this->get('/admin/chatbot')->assertRedirect('/login');$this->put('/admin/chatbot',[])->assertRedirect('/login');
        $this->actingAs(User::factory()->create());$this->get('/admin/chatbot')->assertOk()->assertSee('value="10"',false)->assertSee('value="100"',false);
        $data=['enabled'=>1,'api_key'=>$this->key,'monthly_budget'=>10,'daily_limit'=>100];$this->put('/admin/chatbot',$data)->assertSessionHasNoErrors();
        $this->assertNotSame($this->key,DB::table('ai_chat_settings')->value('api_key'));$this->assertSame($this->key,AiChatSetting::find(1)->api_key);$this->get('/admin/chatbot')->assertOk()->assertDontSee($this->key);
        $this->put('/admin/chatbot',array_replace($data,['daily_limit'=>0]))->assertSessionHasErrors('daily_limit');$this->assertNull(session()->getOldInput('api_key'));
        $this->put('/admin/chatbot',array_replace($data,['api_key'=>'']))->assertSessionHasNoErrors();$this->assertSame($this->key,AiChatSetting::find(1)->api_key);
        $this->put('/admin/chatbot',array_replace($data,['enabled'=>0,'api_key'=>'','remove_key'=>1]))->assertSessionHasNoErrors();$this->assertNull(AiChatSetting::find(1)->api_key);
    }
    public function test_widget_only_appears_when_configured_and_public():void {
        $this->get('/tiendas-de-discos')->assertOk()->assertDontSee('id="disc-chat"',false);$this->enable();
        $this->get('/tiendas-de-discos')->assertOk()->assertSee('id="disc-chat"',false)->assertDontSee($this->key);
        $this->actingAs(User::factory()->create());$this->get('/admin/chatbot')->assertOk()->assertDontSee('id="disc-chat"',false);
    }
    public function test_misspelled_artist_and_translated_or_joined_hits_titles_find_the_real_disc():void {
        $this->enable();$offer=$this->product(12000,[],['format'=>'cd']);$offer->album->update(['artist'=>'Queen','title'=>'Greatest Hits']);
        foreach(['Grandes éxitos','Great Hits','greathits','greatesthits'] as $title){
            $this->fake(['artist'=>'queeen','album'=>$title,'format'=>'cd']);
            $this->postJson('/asistente/buscar',['message'=>'quiero un cd de queeen '.$title,'reset'=>true])->assertOk()->assertJsonPath('results.0.artist','Queen')->assertJsonPath('results.0.title','Greatest Hits')->assertJsonPath('results.0.format','cd')->assertJsonPath('filters.artist','Queen');
        }
        // The correct title must never silently relax a requested format or budget.
        $this->fake(['artist'=>'queeen','album'=>'greathits','format'=>'vinyl']);$this->postJson('/asistente/buscar',['message'=>'queeen greathits vinilo','reset'=>true])->assertOk()->assertJsonCount(0,'results');
        $this->fake(['artist'=>'queeen','album'=>'greathits','format'=>'cd','max_price'=>10000]);$this->postJson('/asistente/buscar',['message'=>'queeen greathits hasta 10 mil','reset'=>true])->assertOk()->assertJsonCount(0,'results');
    }
    public function test_ambiguous_artist_asks_then_uses_a_server_validated_choice_without_another_api_call():void {
        $this->enable();$a=$this->product(12000);$a->album->update(['artist'=>'Blur','title'=>'Parklife']);
        $album=Album::create(['match_key'=>'blue','artist'=>'Blue','title'=>'All Rise']);$this->product(14000,[],['album_id'=>$album->id]);
        $hidden=Album::create(['match_key'=>'blut','artist'=>'Blut','title'=>'Private']);$this->product(100,['portal_limited'=>true,'catalog_visibility_percent'=>0],['album_id'=>$hidden->id]);
        $this->fake(['artist'=>'Blux','album'=>null]);
        $this->postJson('/asistente/buscar',['message'=>'Busco Blux'])->assertOk()->assertJsonCount(0,'results')->assertJsonCount(2,'choices')->assertJsonPath('choices.0.label','Blue')->assertJsonPath('choices.1.label','Blur')->assertDontSee('Blut');
        $this->postJson('/asistente/buscar',['choice'=>1])->assertOk()->assertJsonPath('results.0.artist','Blur');Http::assertSentCount(1);
        $this->postJson('/asistente/buscar',['choice'=>1])->assertUnprocessable();Http::assertSentCount(1);
    }
    public function test_ambiguous_album_can_be_clarified_by_typing_its_name_and_expired_choices_are_rejected():void {
        $this->enable();$first=$this->product(12000);$first->album->update(['artist'=>'Queen','title'=>'Test A']);
        $album=Album::create(['match_key'=>'test-b','artist'=>'Queen','title'=>'Test B']);$this->product(14000,[],['album_id'=>$album->id]);
        $this->fake(['artist'=>'Queen','album'=>'Test C']);$this->postJson('/asistente/buscar',['message'=>'Queen Test C'])->assertOk()->assertJsonCount(2,'choices');
        $this->postJson('/asistente/buscar',['message'=>'Test B'])->assertOk()->assertJsonPath('results.0.title','Test B');Http::assertSentCount(1);
        $this->withSession(['disc_chat'=>['expires'=>time()-5,'choices'=>[['label'=>'Private','filters'=>$this->intent()]]]])->postJson('/asistente/buscar',['choice'=>0])->assertUnprocessable();
    }
    public function test_shared_album_title_asks_for_artist_and_keeps_the_album_after_the_reply():void {
        $this->enable();$first=$this->product(12000,[],['format'=>'cd']);$first->album->update(['artist'=>'Queen','title'=>'Greatest Hits']);
        $album=Album::create(['match_key'=>'other-hits','artist'=>'ABBA','title'=>'Greatest Hits']);$this->product(10000,[],['album_id'=>$album->id,'format'=>'cd']);
        Http::fakeSequence()->push($this->answer($this->intent(['artist'=>null,'album'=>'Greatest Hits','format'=>'cd'])))->push($this->answer($this->intent(['artist'=>'Queen','album'=>null,'format'=>'cd'])));
        $this->postJson('/asistente/buscar',['message'=>'Busco greatest hits en cd'])->assertOk()->assertJsonCount(0,'results')->assertJsonFragment(['message'=>'Hay discos llamados «Greatest Hits» de distintos artistas. ¿De qué artista lo buscas?']);
        $this->postJson('/asistente/buscar',['message'=>'Queen'])->assertOk()->assertJsonPath('results.0.artist','Queen')->assertJsonPath('results.0.title','Greatest Hits')->assertJsonPath('filters.format','cd');
        $requests=Http::recorded();$this->assertSame('artist',json_decode($requests[1][0]['input'],true)['previous_filters']['_clarification']);
    }
}
