<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Cache};
use App\Models\{ApiIntegration,Album,Offer,Store,User,DiscogsRun};
use App\Services\{DiscogsClient,DiscogsMatcher,DiscogsEnrichment,CatalogIdentity,DiscogsWait};

class DiscogsIntegrationTest extends TestCase {
    use RefreshDatabase;
    private string $token='discogs-private-token-example';
    protected function setUp():void {parent::setUp();Http::preventStrayRequests();}
    public function test_large_search_keeps_visible_candidates_without_claiming_an_edition():void {
        $this->settings();$offer=$this->offer();$original=$offer->album_id;
        $results=array_map(fn($id)=>['id'=>$id,'title'=>'Pink Floyd - The Wall','format'=>['Vinyl','LP'],'year'=>2016,'country'=>'Chile','catno'=>'SHDW 411','label'=>['Harvest'],'thumb'=>'https://example.invalid/image'],range(101,105));
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>35],'results'=>$results])]);
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        $match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
        $this->assertSame('ambiguous',$match->status);$this->assertCount(5,json_decode($match->candidates,true));$this->assertSame(35,json_decode($match->evidence,true)['search_total']);
        $this->assertSame($original,$offer->fresh()->album_id);$this->assertNull($match->catalog_edition_id);Http::assertSentCount(1);
        $this->actingAs(User::factory()->create())->get('/admin/integraciones/discogs/publicaciones/'.$offer->id)->assertOk()->assertSee('Coincidencias por confirmar')->assertSee('35 resultados en Discogs.')->assertSee('Pink Floyd - The Wall')->assertSee('Resultado de búsqueda')->assertDontSee('SHDW 411')->assertDontSee('example.invalid/image');
    }
    public function test_legacy_ambiguous_results_can_recover_candidates_without_reprocessing_or_changing_identity():void {
        $this->settings();$offer=$this->offer();$original=$offer->album_id;
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>9],'results'=>[['id'=>101,'title'=>'Pink Floyd - The Wall','format'=>['Vinyl'],'country'=>'Chile','year'=>2016]]])]);
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        DB::table('discogs_identifications')->where('offer_id',$offer->id)->update(['candidates'=>'[]','evidence'=>'[]']);
        $match=DB::table('discogs_identifications')->first();$path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $this->post($path.'/candidatos')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($path)->assertOk()->assertSee('Mostrar candidatos encontrados');
        $this->from($path)->post($path.'/candidatos')->assertRedirect($path)->assertSessionHasNoErrors();
        $after=DB::table('discogs_identifications')->first();$this->assertSame($match->id,$after->id);$this->assertSame('ambiguous',$after->status);$this->assertSame($match->original_identity,$after->original_identity);$this->assertSame($original,$offer->fresh()->album_id);
        $this->get($path)->assertOk()->assertSee('Pink Floyd - The Wall')->assertSee('9 resultados en Discogs.')->assertDontSee('Mostrar candidatos encontrados');
        $this->post($path.'/candidatos')->assertSessionHasNoErrors();Http::assertSentCount(1);
    }
    public function test_recovering_candidates_respects_discogs_wait_and_preserves_previous_result():void {
        $this->settings();$offer=$this->offer();$this->fake();$run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        DB::table('discogs_identifications')->where('offer_id',$offer->id)->update(['status'=>'ambiguous','candidates'=>'[]']);
        Cache::flush();ApiIntegration::discogs()->update(['next_request_at'=>now()->addSeconds(90)]);
        $this->actingAs(User::factory()->create())->post('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/candidatos')->assertSessionHasErrors('discogs');
        $this->assertSame('[]',DB::table('discogs_identifications')->value('candidates'));Http::assertSentCount(2);
    }
    public function test_manual_review_search_filters_by_store_format_and_waits_for_selection():void {
        $this->settings();$offer=$this->offer();$before=$offer->only(['album_id','format','price','availability','url']);
        $results=array_map(fn($id)=>['id'=>$id,'type'=>'release','title'=>'Pink Floyd - The Wall','format'=>['Vinyl','LP'],'year'=>2016,'country'=>'Chile','thumb'=>'https://i.discogs.com/test-small.jpg','cover_image'=>'https://i.discogs.com/test-large.jpg'],range(101,107));
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>7],'results'=>$results]),'api.discogs.com/releases/101'=>Http::response($this->release())]);
        $this->actingAs(User::factory()->create());$path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $search=$this->postJson($path.'/buscar')->assertOk()->assertJsonCount(5,'candidates')->assertJsonPath('format','Vinyl')->assertJsonPath('candidates.0.image','https://i.discogs.com/test-large.jpg');
        Http::assertSent(fn($r)=>str_contains($r->url(),'/database/search')&&$r['format']==='Vinyl'&&$r['barcode']==='0696998021211');
        $this->assertDatabaseCount('discogs_identifications',0);$this->assertDatabaseCount('discogs_runs',0);
        $this->assertSame($before,$offer->fresh()->only(array_keys($before)));
        $token=$search->json('review_token');
        $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>999])->assertUnprocessable();Http::assertSentCount(1);
        ApiIntegration::discogs()->update(['next_request_at'=>null]);
        $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>101])->assertOk();
        $match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();$evidence=json_decode($match->evidence,true);
        $this->assertSame('confirmed',$match->status);$this->assertTrue($evidence['manual_selection']);$this->assertFalse($evidence['edition_confirmed']);$this->assertNull($match->catalog_edition_id);
        $this->assertSame($before['album_id'],$match->original_album_id);$this->assertSame(30000,$offer->fresh()->price);$this->assertSame('vinyl',$offer->fresh()->format);
        $this->assertStringNotContainsString('i.discogs.com',$match->candidates);$this->assertDatabaseCount('catalog_albums',0);$this->assertSame('The Wall',$offer->fresh()->album->title);
        $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>101])->assertUnprocessable();Http::assertSentCount(2);
        $this->post($path.'/revertir')->assertSessionHasNoErrors();$this->assertSame($before['album_id'],$offer->fresh()->album_id);
    }
    public function test_cd_without_barcode_searches_artist_title_and_cd_and_rejects_other_format():void {
        $this->settings();$offer=$this->offer(['title'=>'Pink Floyd - The Wall','format'=>'cd','source_metadata'=>['catalog_number'=>'INTERNAL-123']]);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>2],'results'=>[
            ['id'=>101,'type'=>'release','title'=>'Pink Floyd - The Wall','format'=>['CD'],'cover_image'=>'https://evil.example/image'],
            ['id'=>102,'type'=>'release','title'=>'Pink Floyd - The Wall','format'=>['Vinyl']],
        ]]),'api.discogs.com/releases/101'=>Http::response($this->release())]);
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;$this->postJson($path.'/buscar')->assertUnauthorized();
        $this->actingAs(User::factory()->create());$search=$this->postJson($path.'/buscar')->assertOk()->assertJsonCount(1,'candidates')->assertJsonPath('candidates.0.image',null);
        Http::assertSent(fn($r)=>$r['artist']==='Pink Floyd'&&$r['release_title']==='The Wall'&&$r['format']==='CD'&&!isset($r['barcode'])&&!isset($r['catno']));
        ApiIntegration::discogs()->update(['next_request_at'=>null]);
        $this->postJson($path.'/seleccionar',['review_token'=>$search->json('review_token'),'release_id'=>101])->assertUnprocessable();
        $this->assertDatabaseCount('discogs_identifications',0);$this->assertSame('cd',$offer->fresh()->format);
    }
    public function test_barcode_fallback_keeps_store_format_and_changed_source_requires_new_search():void {
        $this->settings();$offer=$this->offer();$path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        Http::fake(['api.discogs.com/database/search*'=>Http::sequence()->push(['pagination'=>['items'=>0],'results'=>[]])->push(['pagination'=>['items'=>1],'results'=>[['id'=>101,'title'=>'Pink Floyd - The Wall','format'=>['Vinyl']]]])]);
        $this->actingAs(User::factory()->create())->postJson($path.'/buscar')->assertOk()->assertJsonPath('fallback',true);
        ApiIntegration::discogs()->update(['next_request_at'=>null]);
        $search=$this->postJson($path.'/buscar',['fallback'=>true])->assertOk()->assertJsonPath('method','text')->assertJsonCount(1,'candidates');
        Http::assertSent(fn($r)=>!isset($r['barcode'])&&$r['artist']==='Pink Floyd'&&$r['format']==='Vinyl');
        $offer->update(['title'=>'Pink Floyd - Animals']);
        $this->postJson($path.'/seleccionar',['review_token'=>$search->json('review_token'),'release_id'=>101])->assertUnprocessable();Http::assertSentCount(2);
        $other=$this->offer();$this->postJson('/admin/integraciones/discogs/publicaciones/'.$other->id.'/seleccionar',['review_token'=>$search->json('review_token'),'release_id'=>101])->assertUnprocessable();
        $this->assertDatabaseCount('discogs_identifications',0);
    }
    public function test_automatic_barcode_fallback_also_limits_search_to_store_format():void {
        $this->settings();$offer=$this->offer(['format'=>'cd']);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>0],'results'=>[]])]);
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        Http::assertSentCount(3);Http::assertSent(fn($r)=>$r['format']==='CD'&&!isset($r['barcode'])&&($r['artist']??null)==='Pink Floyd');
        $this->assertSame('not_found',DB::table('discogs_identifications')->value('status'));
    }
    public function test_review_candidates_include_genre_style_and_valid_barcodes_and_store_has_cover_preview():void {
        $this->settings();$offer=$this->offer(['image'=>'https://shop.example/cover.jpg']);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>1],'results'=>[
            ['id'=>101,'type'=>'release','title'=>'Pink Floyd - The Wall','format'=>['Vinyl','LP'],'genre'=>['Rock'],'style'=>['Progressive Rock'],'barcode'=>['0696998021211','SHDW 411','Matrix 01','0696998021211'],'label'=>['Harvest'],'catno'=>'SHDW 411'],
        ]])]);
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $this->actingAs(User::factory()->create())->postJson($path.'/buscar')->assertOk()->assertJsonPath('candidates.0.genres.0','Rock')->assertJsonPath('candidates.0.styles.0','Progressive Rock')->assertJsonPath('candidates.0.barcodes.0','0696998021211')->assertJsonCount(1,'candidates.0.barcodes');
        $this->get($path)->assertOk()->assertSee('data-discogs-store-cover',false)->assertSee('https://shop.example/cover.jpg')->assertSee('Ampliar portada de la tienda')->assertSee('<strong data-discogs-store-barcode>0696998021211</strong>',false);
        $offer->update(['image'=>null,'source_metadata'=>['sku'=>'SHOP-123']]);$this->get($path)->assertOk()->assertSee('La tienda no informa una portada.')->assertSee('<strong data-discogs-store-barcode>No informado</strong>',false);
    }
    public function test_discogs_artist_names_and_aliases_are_saved_without_asterisks():void {
        $this->settings();$offer=$this->offer();
        $release=$this->release(['artists'=>[['id'=>45,'name'=>'Pink Floyd* (2)','anv'=>'Pink &#42; Floyd']]]);$this->fake([$release]);
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        $this->assertSame('confirmed',DB::table('discogs_identifications')->value('status'));
        $this->assertSame('Pink Floyd',DB::table('catalog_artists')->value('name'));
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
        foreach(DB::table('catalog_artist_aliases')->pluck('name') as $name)$this->assertStringNotContainsString('*',$name);
        $this->assertSame('The Beatles',app(DiscogsMatcher::class)->artistName('The Beatles*'));
    }
    public function test_artist_marker_cleanup_repairs_existing_discogs_names_and_duplicate_aliases_without_changing_urls():void {
        $artistId=DB::table('catalog_artists')->insertGetId(['identity_key'=>'discogs:999','discogs_id'=>999,'name'=>'A*B','created_at'=>now(),'updated_at'=>now()]);
        $matcher=app(DiscogsMatcher::class);
        foreach(['A*B','AB'] as $alias)DB::table('catalog_artist_aliases')->insert(['artist_id'=>$artistId,'name'=>$alias,'name_key'=>hash('sha256',$matcher->text($alias))]);
        $album=Album::create(['artist'=>'A*B','title'=>'Example','match_key'=>'keep-this-key','identity_source_url'=>'https://www.discogs.com/master/999']);
        $storeAlbum=Album::create(['artist'=>'Store*Band','title'=>'Local','match_key'=>'local-store-example']);
        $before=$album->only(['slug','match_key']);
        $migration=require database_path('migrations/2026_12_03_000200_strip_discogs_artist_asterisks.php');$migration->up();$migration->up();
        $this->assertSame('AB',DB::table('catalog_artists')->where('id',$artistId)->value('name'));
        $this->assertSame(['AB'],DB::table('catalog_artist_aliases')->where('artist_id',$artistId)->pluck('name')->all());
        $this->assertSame('AB',$album->fresh()->artist);$this->assertSame($before,$album->fresh()->only(array_keys($before)));
        $this->assertSame('Store*Band',$storeAlbum->fresh()->artist);
    }
    public function test_misparsed_pompeii_title_falls_back_to_free_text_and_simplified_title_in_the_store_format():void {
        $this->settings();$offer=$this->offer(['title'=>'Pink Floyd At Pompeii – MCMLXXII','format'=>'cd','source_metadata'=>[]]);
        Http::fake(function($request){
            if(str_contains($request->url(),'/releases/101'))return Http::response($this->release(['title'=>'Pink Floyd At Pompeii MCMLXXII','formats'=>[['name'=>'CD','qty'=>'2']]]));
            $found=($request['q']??null)==='pink floyd at pompeii';
            return Http::response(['pagination'=>['items'=>$found?1:0],'results'=>$found?[['id'=>101,'type'=>'release','title'=>'Pink Floyd - Pink Floyd At Pompeii MCMLXXII','format'=>['CD']]]:[]]);
        });
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;$this->actingAs(User::factory()->create());
        $first=$this->postJson($path.'/buscar')->assertOk()->assertJsonPath('fallback',true)->assertJsonPath('next_step',1);
        ApiIntegration::discogs()->update(['next_request_at'=>null]);
        $this->postJson($path.'/buscar',['search_step'=>$first->json('next_step')])->assertOk()->assertJsonPath('next_step',2);
        ApiIntegration::discogs()->update(['next_request_at'=>null]);
        $result=$this->postJson($path.'/buscar',['search_step'=>2])->assertOk()->assertJsonPath('fallback',false)->assertJsonPath('method','general')->assertJsonCount(1,'candidates');
        Http::assertSent(fn($r)=>($r['artist']??null)==='Pink Floyd At Pompeii'&&($r['release_title']??null)==='MCMLXXII');
        Http::assertSent(fn($r)=>($r['q']??null)==='pink floyd at pompeii mcmlxxii'&&!isset($r['artist']));
        Http::assertSent(fn($r)=>($r['q']??null)==='pink floyd at pompeii'&&$r['format']==='CD'&&!isset($r['release_title']));
        Http::assertNotSent(fn($r)=>str_contains($r->url(),'/database/search')&&($r['format']??null)!=='CD');
        $this->assertDatabaseCount('discogs_identifications',0);
        ApiIntegration::discogs()->update(['next_request_at'=>null]);
        $this->postJson($path.'/seleccionar',['review_token'=>$result->json('review_token'),'release_id'=>101])->assertOk();
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);$this->assertSame('cd',$offer->fresh()->format);
    }
    public function test_search_variants_are_bounded_and_background_general_matches_do_not_override_uncertain_identity():void {
        $this->settings();$offer=$this->offer(['title'=>'Pink Floyd At Pompeii – MCMLXXII','format'=>'vinyl','source_metadata'=>[]]);$before=$offer->album_id;
        Http::fake(function($r){
            if(str_contains($r->url(),'/releases/101'))return Http::response($this->release(['title'=>'Pink Floyd At Pompeii MCMLXXII']));
            $found=($r['q']??null)==='pink floyd at pompeii';
            return Http::response(['pagination'=>['items'=>$found?1:0],'results'=>$found?[['id'=>101,'title'=>'Pink Floyd - Pink Floyd At Pompeii MCMLXXII']]:[]]);
        });
        $queries=app(DiscogsMatcher::class)->searchQueries($offer);$this->assertCount(3,$queries);foreach($queries as $query)$this->assertSame('Vinyl',$query['format']);
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        $this->assertSame('completed',$run->fresh()->status);$this->assertSame('ambiguous',DB::table('discogs_identifications')->value('status'));$this->assertSame($before,$offer->fresh()->album_id);
        $this->actingAs(User::factory()->create())->postJson('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/buscar',['search_step'=>4])->assertUnprocessable();
    }
    private function fakeArtistReferences(bool $differentArtist=false):void {
        $releases=[$this->release(),$this->release(['id'=>102,'country'=>'US','artists'=>[['id'=>$differentArtist?999:45,'name'=>'Pink Floyd']]])];
        $responses=['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>2],'results'=>array_map(fn($r)=>['id'=>$r['id'],'type'=>'release','title'=>'Pink Floyd - The Wall','format'=>['Vinyl'],'cover_image'=>'https://i.discogs.com/'.$r['id'].'.jpg'],$releases)])];
        foreach($releases as $release)$responses['api.discogs.com/releases/'.$release['id']]=Http::response($release);Http::fake($responses);
    }
    public function test_artist_review_is_private_and_processes_only_matching_unconfirmed_products():void {
        $this->settings();$offer=$this->offer(['image'=>'https://shop.example/the-wall.jpg']);
        $otherAlbum=Album::create(['artist'=>'Queen','title'=>'Jazz','match_key'=>'queen-jazz-artist-test']);$other=$this->offer(['title'=>'Queen - Jazz','album_id'=>$otherAlbum->id]);
        $this->fakeArtistReferences();
        $this->get('/admin/publicaciones/revision-discogs/artista')->assertRedirect('/login');
        $this->postJson('/admin/publicaciones/revision-discogs/artista',['artist'=>'Pink Floyd','cover_min'=>85])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->get('/admin/publicaciones/revision-discogs/artista?artist=Pink%20Floyd')->assertOk()->assertSee('Analizar por artista')->assertSee('Procesar este artista ahora');
        $start=$this->postJson('/admin/publicaciones/revision-discogs/artista',['artist'=>'Pink Floyd','cover_min'=>85])->assertOk()->assertJsonPath('total',1);
        $run=DiscogsRun::findOrFail($start->json('id'));$this->assertSame('artist',$run->mode);$this->assertSame('artist_taxonomy',$run->options['scope']);
        $this->getJson('/admin/integraciones/discogs/directo/'.$run->id)->assertOk();
        $this->advance($run,20);$this->assertSame('completed',$run->fresh()->status);
        $match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();$this->assertSame('confirmed',$match->status);$this->assertTrue(json_decode($match->evidence,true)['artist_only']);
        $this->assertNull($match->catalog_edition_id);$this->assertSame('Pink Floyd',$offer->fresh()->album->artist);$this->assertSame('vinyl',$offer->fresh()->format);$this->assertSame(30000,$offer->fresh()->price);
        $this->assertDatabaseMissing('discogs_identifications',['offer_id'=>$other->id]);
        $this->get('/admin/publicaciones/revision-discogs/registro/'.$run->id)->assertOk()->assertSee('Pink Floyd')->assertSee('Ver artista en Discogs');
        $this->get('/admin/publicaciones/revision-discogs?status=manual')->assertOk()->assertDontSee($offer->title);
        $this->travel(1)->minutes();
        $token=$this->postJson('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/buscar')->assertOk()->json('review_token');
        $this->postJson('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/seleccionar',['review_token'=>$token,'release_id'=>101])->assertOk();
        $this->assertFalse(app(\App\Services\DiscogsArtistRuns::class)->manual()->where('id',$offer->id)->exists());
        $this->get('/admin/publicaciones/revision-discogs/publicaciones/'.$offer->id)->assertOk()->assertSee('Identificación de publicación');
        $again=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd',85);$this->assertSame(0,$again->total);
    }
    public function test_different_discogs_artist_ids_stay_manual_and_logs_keep_original_result():void {
        $this->settings();$offer=$this->offer(['image'=>'https://shop.example/the-wall.jpg']);$this->fakeArtistReferences(true);
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd',85);$this->advance($run,20);
        $this->assertSame('ambiguous',DB::table('discogs_identifications')->value('status'));
        $result=json_decode(DB::table('discogs_run_items')->where('run_id',$run->id)->value('result'),true);$this->assertSame('ambiguous',$result['status']);
        $this->actingAs(User::factory()->create())->get('/admin/publicaciones/revision-discogs?status=manual')->assertOk()->assertSee($offer->title);
        DB::table('discogs_identifications')->where('offer_id',$offer->id)->update(['status'=>'confirmed']);
        $this->get('/admin/publicaciones/revision-discogs/registro/'.$run->id)->assertOk()->assertSee('artistas diferentes con nombres similares');
    }
    public function test_artist_processing_does_not_need_a_cover_and_pauses_are_respected():void {
        $this->settings();$offer=$this->offer();$this->fakeArtistReferences();
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd',50);
        $this->actingAs(User::factory()->create())->postJson('/admin/integraciones/discogs/recorridos/'.$run->id.'/pause')->assertOk();
        $this->postJson('/admin/integraciones/discogs/directo/'.$run->id.'/avanzar')->assertOk()->assertJsonPath('status','paused');Http::assertNothingSent();
        $this->postJson('/admin/integraciones/discogs/recorridos/'.$run->id.'/resume')->assertOk();$this->advance($run,20);
        $this->assertSame('confirmed',DB::table('discogs_identifications')->value('status'));$this->assertNotNull($offer->fresh()->catalog_identity_id);
    }
    public function test_new_store_products_are_enqueued_once_without_discogs_calls_during_import():void {
        $this->settings();
        $store=Store::create(['name'=>'New import','url'=>'https://example.com','platform'=>'shopify','currency'=>'MXN','active'=>true]);
        $product=['title'=>'Pink Floyd - The Wall','handle'=>'the-wall','tags'=>['Vinilos','Nuevos'],'body_html'=>'','variants'=>[['id'=>10,'title'=>'Default Title','price'=>'39990','available'=>true]]];
        $this->mock(\App\Services\StoreClient::class,function($mock)use($product){$mock->shouldReceive('get')->withArgs(fn($base,$path,...$rest)=>$path==='/cart.js')->andReturn(['currency'=>'MXN']);$mock->shouldReceive('get')->withArgs(fn($base,$path,...$rest)=>$path==='/products.json')->andReturn(['products'=>[$product]]);});
        app(\App\Services\CatalogImporter::class)->run(\App\Models\ScrapeRun::create(['store_id'=>$store->id]));
        $incoming=DiscogsRun::where('mode','incoming')->firstOrFail();$this->assertSame(1,$incoming->total);$this->assertSame(0,$incoming->processed);
        app(\App\Services\CatalogImporter::class)->run(\App\Models\ScrapeRun::create(['store_id'=>$store->id]));
        $this->assertDatabaseCount('discogs_run_items',1);$this->assertDatabaseCount('discogs_runs',1);Http::assertNothingSent();
        $this->fakeArtistReferences();$this->advance($incoming,20);$this->assertSame('confirmed',DB::table('discogs_identifications')->value('status'));
    }
    public function test_artist_input_treats_wildcards_literally_and_threshold_is_validated():void {
        $this->settings();$this->offer();$this->actingAs(User::factory()->create());
        $this->assertSame(0,app(\App\Services\DiscogsArtistRuns::class)->matching('%')->count());
        $this->postJson('/admin/publicaciones/revision-discogs/artista',['artist'=>'Pink Floyd','cover_min'=>101])->assertUnprocessable();
        $this->postJson('/admin/publicaciones/revision-discogs/artista',['artist'=>' ','cover_min'=>85])->assertUnprocessable();
    }
    public function test_artist_hint_recovers_misparsed_album_without_claiming_an_unsupported_exact_edition():void {
        $this->settings();$offer=$this->offer(['title'=>'Pink Floyd At Pompeii – MCMLXXII','format'=>'cd','source_metadata'=>[],'image'=>'https://shop.example/pompeii.jpg']);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>1],'results'=>[['id'=>101,'type'=>'release','title'=>'Pink Floyd - Pink Floyd At Pompeii MCMLXXII','format'=>['CD'],'cover_image'=>'https://i.discogs.com/pompeii.jpg']]]),
            'api.discogs.com/releases/101'=>Http::response($this->release(['title'=>'Pink Floyd At Pompeii MCMLXXII','formats'=>[['name'=>'CD','qty'=>'2']]]))]);
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd',90);$this->advance($run,20);
        $match=DB::table('discogs_identifications')->value('status');$this->assertSame('confirmed',$match);$this->assertSame('Pink Floyd',$offer->fresh()->album->artist);$this->assertNull(DB::table('discogs_identifications')->value('catalog_edition_id'));
    }
    public function test_artist_hint_does_not_replace_a_different_performer_and_manual_classification_is_preserved():void {
        $this->settings();$tribute=$this->offer(['title'=>'Pink Floyd Tribute Band - The Wall','source_metadata'=>[]]);
        $this->assertFalse(app(DiscogsMatcher::class)->evaluate($tribute,$this->release(),'automatic','Pink Floyd')['accepted']);
        $protected=$this->offer(['reviewed'=>true,'image'=>'https://shop.example/protected.jpg']);$original=$protected->album_id;$this->fakeArtistReferences();
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd',85);$this->advance($run,30);
        $this->assertSame('confirmed',DB::table('discogs_identifications')->where('offer_id',$protected->id)->value('status'));$this->assertSame('Pink Floyd',$protected->fresh()->album->artist);$this->assertSame('The Wall',$protected->fresh()->album->title);
    }
    public function test_artist_run_keeps_album_title_and_does_not_assign_an_edition_even_with_a_unique_barcode():void {
        $this->settings();$offer=$this->offer(['image'=>'https://shop.example/the-wall.jpg']);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>1],'results'=>[['id'=>101,'type'=>'release','title'=>'Pink Floyd - The Wall','format'=>['Vinyl'],'cover_image'=>'https://i.discogs.com/the-wall.jpg']]]),'api.discogs.com/releases/101'=>Http::response($this->release())]);
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd',90);$this->advance($run,20);
        $match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();$this->assertSame('confirmed',$match->status);$this->assertNull($match->catalog_edition_id);$this->assertFalse(app(\App\Services\DiscogsArtistRuns::class)->manual()->where('id',$offer->id)->exists());
    }
    public function test_old_visual_preferences_do_not_block_artist_classification():void {
        $this->settings();$offer=$this->offer(['image'=>'https://shop.example/the-wall.jpg']);$this->fakeArtistReferences();
        $this->actingAs(User::factory()->create());
        $response=$this->postJson('/admin/publicaciones/revision-discogs/artista',['artist'=>'Pink Floyd','cover_level'=>'low'])->assertOk();
        $run=DiscogsRun::findOrFail($response->json('id'));$this->advance($run,20);
        $this->assertSame('confirmed',DB::table('discogs_identifications')->value('status'));$this->assertNotNull($offer->fresh()->catalog_identity_id);
        $this->assertFalse(app(\App\Services\DiscogsArtistRuns::class)->manual()->where('id',$offer->id)->exists());
        $this->postJson('/admin/publicaciones/revision-discogs/artista',['artist'=>'Pink Floyd','cover_level'=>'none'])->assertUnprocessable();
    }
    public function test_artist_only_classification_falls_back_to_artist_search_and_preserves_album_and_store_fields():void {
        $this->settings();$album=Album::create(['artist'=>'PINK FLOYD','title'=>'Wish You Where Here','match_key'=>'pink-floyd-local-typo']);
        $offer=$this->offer(['title'=>'Pink Floyd - Wish You Where Here','album_id'=>$album->id,'source_metadata'=>['edition_year'=>1999,'label'=>'Other label'],'image'=>null,'reviewed'=>true,'condition'=>'used']);
        $before=$offer->only(['title','format','condition','price','availability','url','image']);
        Http::fake(function($r){
            if(str_contains($r->url(),'/releases/101'))return Http::response($this->release(['title'=>'Animals','master_id'=>999]));
            if(str_contains($r->url(),'/releases/102'))return Http::response($this->release(['id'=>102,'title'=>'The Wall','master_id'=>202,'country'=>'US']));
            $artistOnly=isset($r['artist'])&&!isset($r['release_title'])&&!isset($r['q']);
            return Http::response(['pagination'=>['items'=>$artistOnly?2:0],'results'=>$artistOnly?array_map(fn($id)=>['id'=>$id,'title'=>'Pink Floyd - Reference','format'=>['Vinyl']], [101,102]):[]]);
        });
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd');$this->advance($run,20);
        $this->assertSame('confirmed',DB::table('discogs_identifications')->value('status'));$this->assertSame('Pink Floyd',$offer->fresh()->album->artist);$this->assertSame('Wish You Where Here',$offer->fresh()->album->title);
        $this->assertSame($before,$offer->fresh()->only(array_keys($before)));$this->assertDatabaseCount('catalog_editions',0);$this->assertDatabaseCount('catalog_albums',0);
        Http::assertNotSent(fn($r)=>parse_url($r->url(),PHP_URL_HOST)==='i.discogs.com');
        $this->actingAs(User::factory()->create())->post('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/revertir')->assertSessionHasNoErrors();
        $this->assertSame($album->id,$offer->fresh()->album_id);
    }
    public function test_old_paused_visual_progress_and_an_image_change_do_not_block_artist_classification():void {
        $this->settings();$offer=$this->offer(['image'=>'https://shop.example/old.jpg']);$this->fakeArtistReferences();
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd');
        $state=['fingerprint'=>app(CatalogIdentity::class)->fingerprint($offer),'image'=>$offer->image,'token'=>'expired-token','comparison'=>['complete'=>true,'results'=>[]],
            'candidates'=>[['id'=>101],['id'=>102]],'total'=>2,'details'=>[$this->release(['id'=>102])]];
        DB::table('discogs_run_items')->where('run_id',$run->id)->update(['progress'=>json_encode($state)]);$offer->update(['image'=>'https://shop.example/new.jpg']);
        $this->advance($run,20);$this->assertSame('confirmed',DB::table('discogs_identifications')->value('status'));$this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
    }
    private function settings():ApiIntegration {
        $s=ApiIntegration::discogs();$s->update(['enabled'=>true,'secret'=>$this->token,'options'=>['requests_per_minute'=>15,'usage_authorized'=>true]]);return $s;
    }
    public function test_artist_analysis_saves_album_taxonomy_and_preserves_it_on_price_updates():void {
        $this->settings();$offer=$this->offer();$this->fakeArtistReferences();
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd');$this->advance($run,20);
        $offer->refresh();$this->assertSame(['Rock'],$offer->discogs_genres);$this->assertSame(['Progressive Rock'],$offer->discogs_styles);$this->assertSame('classified',$offer->discogs_taxonomy_status);
        $this->assertDatabaseCount('catalog_editions',0);$this->assertDatabaseCount('catalog_albums',0);
        $offer->update(['price'=>29000,'stock_quantity'=>3]);$this->assertSame(['Rock'],$offer->fresh()->discogs_genres);
        $this->actingAs(User::factory()->create())->get('/admin/publicaciones/revision-discogs/publicaciones/'.$offer->id)->assertOk()->assertSee('Género y estilo')->assertSee('Progressive Rock');
        $this->get('/admin/publicaciones/revision-discogs?status=confirmed&genre=Rock&style=Progressive%20Rock')->assertOk()->assertSee($offer->title);
        $this->get('/admin/publicaciones/revision-discogs?status=confirmed&genre=Jazz')->assertOk()->assertDontSee($offer->title);
        $offer->update(['title'=>'Pink Floyd - Animals']);$this->assertNull($offer->fresh()->discogs_taxonomy_checked_at);$this->assertNull($offer->fresh()->discogs_genres);
    }
    public function test_confirmed_artists_can_be_completed_without_changing_identity_or_repeating_completed_taxonomy():void {
        $this->settings();$offer=$this->offer();$this->fakeArtistReferences();$service=app(\App\Services\DiscogsArtistRuns::class);
        $first=$service->start('Pink Floyd');$this->advance($first,20);
        $before=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();$oldResult=DB::table('discogs_run_items')->where('run_id',$first->id)->value('result');
        DB::table('offers')->where('id',$offer->id)->update(['discogs_genres'=>null,'discogs_styles'=>null,'discogs_taxonomy_checked_at'=>null,'discogs_taxonomy_status'=>null]);
        $this->assertSame(0,$service->matching('Pink Floyd')->count());$this->assertSame(1,$service->matching('Pink Floyd',true)->count());
        $this->actingAs(User::factory()->create())->get('/admin/publicaciones/revision-discogs?status=taxonomy')->assertOk()->assertSee($offer->title);
        $second=$service->start('Pink Floyd',null,true);$this->advance($second,20);$this->assertSame('completed',$second->fresh()->status);
        $after=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
        foreach(['id','status','original_album_id','resolved_album_id','original_identity','fingerprint'] as $field)$this->assertSame($before->$field,$after->$field);
        $this->assertSame(['Rock'],$offer->fresh()->discogs_genres);$this->assertSame($oldResult,DB::table('discogs_run_items')->where('run_id',$first->id)->value('result'));
        $this->assertSame(0,$service->start('Pink Floyd',null,true)->total);
        $this->get('/admin/publicaciones/revision-discogs?status=taxonomy')->assertOk()->assertDontSee($offer->title);
    }
    public function test_taxonomy_never_uses_a_different_album_artist_or_format_and_conflicts_remain_pending():void {
        $offer=$this->offer();$taxonomy=app(\App\Services\DiscogsTaxonomy::class);
        foreach([
            $this->release(['title'=>'Animals']),
            $this->release(['artists'=>[['id'=>999,'name'=>'Pink Floyd']]]),
            $this->release(['formats'=>[['name'=>'CD']]])
        ] as $release){$result=$taxonomy->classify($offer,[$release],45,'Pink Floyd');$this->assertSame('unmatched_album',$result['status']);$this->assertSame([],$result['genres']);}
        $result=$taxonomy->classify($offer,[$this->release(),$this->release(['id'=>102,'master_id'=>999])],45,'Pink Floyd');$this->assertSame('ambiguous_album',$result['status']);$this->assertSame([],$result['styles']);
        $offer->album->update(['title'=>'FINAL CUT']);$offer->title='Pink Floyd - The Final Cut';
        $result=$taxonomy->classify($offer,[$this->release(['title'=>'The Final Cut','styles'=>[]])],45,'Pink Floyd');$this->assertSame('partial',$result['status']);$this->assertSame(['Rock'],$result['genres']);
    }
    public function test_missing_album_taxonomy_does_not_revoke_a_confirmed_artist():void {
        $this->settings();$offer=$this->offer();$this->fakeArtistReferences();$service=app(\App\Services\DiscogsArtistRuns::class);
        $run=$service->start('Pink Floyd');$this->advance($run,20);
        DB::table('offers')->where('id',$offer->id)->update(['discogs_genres'=>null,'discogs_styles'=>null,'discogs_taxonomy_status'=>null,'discogs_taxonomy_checked_at'=>null]);
        $offer->fresh()->album->update(['title'=>'Local album with no reference']);
        DB::table('offers')->where('id',$offer->id)->update(['title'=>'Pink Floyd - Local album with no reference']);
        $run=$service->start('Pink Floyd',null,true);$this->advance($run,20);
        $this->assertSame('confirmed',DB::table('discogs_identifications')->where('offer_id',$offer->id)->value('status'));
        $this->assertSame('unmatched_album',$offer->fresh()->discogs_taxonomy_status);$this->assertSame([],$offer->fresh()->discogs_genres);
    }
    public function test_manual_selection_also_saves_taxonomy_for_the_same_album():void {
        $this->settings();$offer=$this->offer();$this->fakeArtistReferences();$this->actingAs(User::factory()->create());$path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $token=$this->postJson($path.'/buscar')->assertOk()->json('review_token');
        ApiIntegration::where('provider','discogs')->update(['next_request_at'=>null]);
        $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>101])->assertOk();
        $this->assertSame(['Rock'],$offer->fresh()->discogs_genres);$this->assertSame(['Progressive Rock'],$offer->fresh()->discogs_styles);
    }
    public function test_artist_batch_checks_three_references_and_uses_the_best_album():void {
        $this->settings();
        $offer=$this->offer();
        $responses=[];
        $results=[];
        foreach(['Animals','The Wall','Meddle','The Wall'] as $index=>$title){
            $id=101+$index;
            $results[]=['id'=>$id,'title'=>'Pink Floyd - '.$title,'format'=>['Vinyl']];
            $responses['api.discogs.com/releases/'.$id]=Http::response($this->release(['id'=>$id,'title'=>$title,'styles'=>['Style '.$id]]));
        }
        $responses['api.discogs.com/database/search*']=Http::response(['results'=>$results]);
        Http::fake($responses);
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd');
        $this->advance($run);
        $this->assertSame(['Style 102'],$offer->fresh()->discogs_styles);
        Http::assertNotSent(fn($request)=>str_ends_with($request->url(),'/releases/104'));
    }
    public function test_single_review_recovers_a_misspelled_album_without_showing_other_albums():void {
        $this->settings();
        $album=Album::create(['artist'=>'Pink Floyd','title'=>'Saurcerful Of Secrets','match_key'=>'needle-secrets']);
        $offer=$this->offer(['album_id'=>$album->id,'title'=>$album->title,'source_metadata'=>[]]);
        Http::fake(function($request){
            $titles=['Atom Heart Mother','Not Now John'];
            if(($request['release_title']??null)==='secrets')$titles[]='A Saucerful of Secrets';
            return Http::response(['results'=>array_map(fn($i,$t)=>['id'=>101+$i,'title'=>'Pink Floyd - '.$t,'format'=>['Vinyl']],array_keys($titles),$titles)]);
        });
        $this->actingAs(User::factory()->create());
        $step=0;
        do{
            $this->travel(1)->minutes();
            $response=$this->postJson('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/buscar',['search_step'=>$step])->assertOk();
            $step=$response->json('next_step');
        }while($step!==null);
        $response->assertJsonCount(1,'candidates')->assertJsonPath('candidates.0.title','Pink Floyd - A Saucerful of Secrets');
    }
    public function test_manual_barcode_lookup_of_unclassified_misspelled_store_title():void {
        $this->settings();
        $offer=$this->offer(['album_id'=>null,'title'=>'VINILO PINK FLOYD : OBSURED BY CLOUDS','source_metadata'=>['barcode'=>'888751842410']]);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['results'=>[
            ['id'=>101,'title'=>'Pink Floyd - Obscured By Clouds','format'=>['Vinyl'],'barcode'=>['8 88751 84241 0']],
            ['id'=>102,'title'=>'Pink Floyd - Obscured By Clouds','format'=>['Vinyl'],'barcode'=>['0888751842410']],
            ['id'=>103,'title'=>'Pink Floyd - Obscured By Clouds','format'=>['CD'],'barcode'=>['888751842410']],
        ]])]);
        $expected=app(DiscogsMatcher::class)->expected($offer);
        $this->assertSame('PINK FLOYD',$expected['artist']);
        $this->actingAs(User::factory()->create())->postJson('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/buscar')
            ->assertOk()->assertJsonCount(2,'candidates')->assertJsonPath('candidates.0.id',101);
        Http::assertSent(fn($request)=>$request['barcode']==='888751842410'&&$request['format']==='Vinyl');
    }
    public function test_equivalent_barcodes_auto_confirm_artist_and_anniversary_album_taxonomy():void {
        $this->settings();
        $offer=$this->offer(['title'=>'VINILO PINK FLOYD : DARK SIDE OF THE MOON (50TH ANNIVERSARY)','album_id'=>null,'source_metadata'=>['barcode'=>'196587202712']]);
        $candidate=['id'=>101,'title'=>'Pink Floyd - The Dark Side Of The Moon','barcode'=>['0196587202712'],'format'=>['Vinyl']];
        $release=$this->release(['title'=>'The Dark Side Of The Moon','identifiers'=>[['type'=>'Barcode','value'=>'1 96587 20271 2']]]);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['results'=>[$candidate,array_replace($candidate,['id'=>102])]]),'api.discogs.com/releases/101'=>Http::response($release)]);
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $token=$this->actingAs(User::factory()->create())->postJson($path.'/buscar')->assertOk()->assertJsonPath('automatic_id',101)->json('review_token');
        $this->travel(1)->minutes();
        $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>101,'automatic'=>1])->assertOk();
        $this->assertTrue(json_decode(DB::table('discogs_identifications')->value('evidence'),true)['automatic_selection']);
        $this->assertSame(['Rock'],$offer->fresh()->discogs_genres);
    }
    public function test_local_categories_classify_explicit_markers_and_allow_manual_correction():void {
        $this->settings();
        Http::fake();
        $compilation=$this->offer(['album_id'=>null,'title'=>'VINILO VARIOUS ARTISTS / The Many Faces of Pink Floyd']);
        $soundtrack=$this->offer(['album_id'=>null,'title'=>'Pink Floyd - More (OST)']);
        $standalone=$this->offer(['album_id'=>null,'title'=>'Pink Floyd - More Soundtrack']);
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd');
        $this->advance($run);
        $this->assertSame('Varios',$compilation->fresh()->album->artist);
        $this->assertSame('OST',$soundtrack->fresh()->album->artist);
        $this->assertSame('OST',$standalone->fresh()->album->artist);
        $this->assertSame('The Many Faces of Pink Floyd',$compilation->fresh()->album->title);
        $path='/admin/integraciones/discogs/publicaciones/'.$compilation->id;
        $this->actingAs(User::factory()->create())->postJson($path.'/buscar')->assertOk()->assertJsonPath('classified',true);
        $this->post($path.'/clasificar',['category'=>'OST'])->assertRedirect();
        $this->assertSame('OST',$compilation->fresh()->album->artist);
        $this->post($path.'/revertir')->assertRedirect();
        $this->assertNull($compilation->fresh()->album_id);
        Http::assertNothingSent();
    }
    public function test_review_recognizes_artist_and_album_without_separator_in_cd_title():void {
        $this->settings();
        $offer=$this->offer(['album_id'=>null,'title'=>'PINK FLOYD The Wall','format'=>'cd','source_metadata'=>[]]);
        Http::fake([
            'api.discogs.com/database/search*'=>Http::response(['results'=>[
                ['id'=>101,'title'=>'Pink Floyd - The Wall','format'=>['CD']],
                ['id'=>102,'title'=>'Pink Floyd - The Wall','format'=>['Vinyl']],
                ['id'=>103,'title'=>'Pink Floyd - Animals','format'=>['CD']],
            ]]),
            'api.discogs.com/releases/101'=>Http::response($this->release(['formats'=>[['name'=>'CD']]])),
        ]);
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $token=$this->actingAs(User::factory()->create())->postJson($path.'/buscar')->assertOk()
            ->assertJsonCount(1,'candidates')->assertJsonPath('candidates.0.id',101)->json('review_token');
        Http::assertSent(fn($request)=>$request['q']==='pink floyd the wall'&&$request['format']==='CD');
        $this->travel(1)->minutes();
        $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>101])->assertOk();
        $this->assertSame('The Wall',$offer->fresh()->album->title);
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
    }
    public function test_review_retries_a_varios_fallback_and_finds_reordered_compilation_title():void {
        $this->settings();
        $offer=$this->offer(['album_id'=>null,'title'=>'PINK FLOYD The best of / a foot in the door','source_metadata'=>[]]);
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $this->actingAs(User::factory()->create())->post($path.'/clasificar',['category'=>'Varios'])->assertRedirect();
        DB::table('discogs_identifications')->where('offer_id',$offer->id)->update(['evidence'=>json_encode(['artist_only'=>true,'local_category'=>'Varios','manual_selection'=>false])]);
        $album='A Foot In The Door (The Best Of Pink Floyd)';
        Http::fake([
            'api.discogs.com/database/search*'=>Http::response(['results'=>[['id'=>101,'title'=>'Pink Floyd - '.$album,'format'=>['Vinyl']]]]),
            'api.discogs.com/releases/101'=>Http::response($this->release(['title'=>$album])),
        ]);
        $token=$this->postJson($path.'/buscar')->assertOk()->assertJsonPath('candidates.0.id',101)->json('review_token');
        Http::assertSent(fn($request)=>($request['artist']??null)==='PINK FLOYD'&&$request['release_title']==='a foot in the door'&&$request['format']==='Vinyl');
        $this->travel(1)->minutes();
        $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>101])->assertOk();
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
        $this->assertSame(['Rock'],$offer->fresh()->discogs_genres);
    }
    public function test_discogs_search_ignores_format_prefix_and_anniversary_without_losing_album_numbers():void {
        $this->settings();
        $album=Album::create(['artist'=>'LP','title'=>'Pink Floyd / The Dark Side Of The Moon (50th Anniversary)','match_key'=>'format-as-artist']);
        $offer=$this->offer(['title'=>'LP – '.$album->title,'album_id'=>$album->id,'source_metadata'=>[]]);
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['results'=>[
            ['id'=>101,'title'=>'Pink Floyd - The Dark Side Of The Moon','format'=>['Vinyl']],
            ['id'=>102,'title'=>'Pink Floyd - The Dark Side Of The Moon','format'=>['CD']],
        ]])]);
        $this->actingAs(User::factory()->create())->postJson('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/buscar')
            ->assertOk()->assertJsonCount(1,'candidates')->assertJsonPath('candidates.0.id',101);
        Http::assertSent(fn($request)=>$request['artist']==='Pink Floyd'&&$request['release_title']==='The Dark Side Of The Moon'&&$request['format']==='Vinyl');
        $matcher=app(DiscogsMatcher::class);
        $other=$this->offer(['album_id'=>null,'title'=>'2CD | AC/DC / Live Vol. 2 [30 aniversario]','format'=>'cd']);
        $this->assertSame(['artist'=>'AC/DC','title'=>'Live Vol. 2'],$matcher->expected($other));
        $this->assertSame(0,$matcher->albumTitleRank('Live Vol. 2','Live Vol. 1'));
    }
    public function test_discogs_search_normalizes_featured_credits_and_single_size():void {
        $this->settings();
        $offer=$this->offer(['title'=>'Pink Floyd Featuring Andriy Khlyvnyuk – Hey Hey Rise Up; Single 7”','album_id'=>null,'source_metadata'=>[]]);
        $release=$this->release(['title'=>'Hey Hey Rise Up','artists'=>[['id'=>45,'name'=>'Pink Floyd'],['id'=>46,'name'=>'Андрій Хливнюк']]]);
        Http::fake([
            'api.discogs.com/database/search*'=>Http::response(['results'=>[
                ['id'=>101,'title'=>'Pink Floyd Featuring Андрій Хливнюк - Hey Hey Rise Up','format'=>['Vinyl','7"','Single']],
            ]]),
            'api.discogs.com/releases/101'=>Http::response($release),
        ]);
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $this->actingAs(User::factory()->create())->postJson($path.'/buscar')->assertOk()
            ->assertJsonCount(1,'candidates')->assertJsonPath('candidates.0.id',101);
        Http::assertSent(fn($request)=>$request['artist']==='Pink Floyd'&&$request['release_title']==='Hey Hey Rise Up'&&$request['format']==='Vinyl');
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd');
        $this->advance($run);
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
        $this->assertSame(['Rock'],$offer->fresh()->discogs_genres);
    }
    public function test_manual_search_uses_entered_album_text_and_keeps_store_format():void {
        $this->settings();
        $offer=$this->offer(['title'=>'Vinilo – Pink Floyd – Wish You Were Here – 50 – (3LP BOX SET 50th Anniversary) | Envío Gratis']);
        $query='Pink Floyd – Wish You Were Here BOX SET 50th Anniversary';
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['results'=>[
            ['id'=>101,'title'=>'Pink Floyd - Wish You Were Here','format'=>['Vinyl'],'barcode'=>['0696998021211']],
            ['id'=>102,'title'=>'Pink Floyd - Wish You Were Here','format'=>['CD']],
        ]])]);
        $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
        $this->actingAs(User::factory()->create())->get($path)->assertOk()->assertSee('Buscar en Discogs');
        $this->postJson($path.'/buscar',['query'=>'Vinilo – '.$query.' [Vinyl]'])->assertOk()->assertJsonCount(1,'candidates')
            ->assertJsonPath('candidates.0.id',101)->assertJsonPath('automatic_id',null)->assertJsonPath('fallback',false);
        Http::assertSent(fn($request)=>$request['q']===$query&&$request['format']==='Vinyl'&&!isset($request['barcode']));
        $cd=$this->offer(['title'=>'CD – Pink Floyd – The Wall Discovery Edition','format'=>'cd','source_metadata'=>[]]);
        $this->assertSame(['type'=>'release','artist'=>'Pink Floyd','release_title'=>'The Wall Discovery Edition','format'=>'CD','per_page'=>5],app(DiscogsMatcher::class)->textQuery($cd));
        $this->assertDatabaseCount('discogs_identifications',0);
    }
    public function test_barcode_search_fallback_and_taxonomy_match_annotated_store_titles():void {
        $this->settings();
        $this->actingAs(User::factory()->create());
        $searchResults=[];
        Http::fake(['api.discogs.com/database/search*'=>function($request)use(&$searchResults){
            return Http::response(['results'=>$searchResults[$request['q']??'']??[]]);
        }]);
        foreach([
            ['194397403312','vinyl','Vinyl','vVINILO PINK FLOYD : LIVE IN KNEBWORTH 1990 (2LP)','Live At Knebworth 1990'],
            ['0198029936520','cd','CD','PINK FLOYD : LIVE FROM THE LOS ANGELES SPORTS ARENA, APRIL 26TH, 1975 (2CD) (RSD 2026)','Live From The Los Angeles Sports Arena, April 26th , 1975'],
        ] as $index=>[$code,$format,$discogsFormat,$title,$reference]){
            $offer=$this->offer(['album_id'=>null,'title'=>$title,'format'=>$format,'source_metadata'=>['barcode'=>$code]]);
            $id=201+$index;
            $searchResults[$code]=[['id'=>$id,'title'=>'Pink Floyd - '.$reference,'format'=>[$discogsFormat],'barcode'=>[$code]]];
            Http::fake([
                'api.discogs.com/releases/'.$id=>Http::response($this->release(['id'=>$id,'title'=>$reference,'formats'=>[['name'=>$discogsFormat]],'identifiers'=>[['type'=>'Barcode','value'=>$code]]])),
            ]);
            $path='/admin/integraciones/discogs/publicaciones/'.$offer->id;
            foreach([[],['query'=>$code]] as $input){
                $this->travel(1)->minutes();
                $this->postJson($path.'/buscar',$input)->assertOk()->assertJsonPath('next_step',1);
                $this->travel(1)->minutes();
                $token=$this->postJson($path.'/buscar',$input+['search_step'=>1])->assertOk()
                    ->assertJsonPath('automatic_id',$id)->json('review_token');
            }
            $this->travel(1)->minutes();
            $this->postJson($path.'/seleccionar',['review_token'=>$token,'release_id'=>$id,'automatic'=>1])->assertOk();
            $this->assertSame(['Rock'],$offer->fresh()->discogs_genres);
            $this->assertSame(['Progressive Rock'],$offer->fresh()->discogs_styles);
        }
    }
    private function offer(array $extra=[],?Store $store=null):Offer {
        $store??=Store::create(['name'=>'Shop '.Store::count(),'url'=>'https://shop'.Store::count().'.example','platform'=>'woocommerce','active'=>true]);
        $album=Album::firstOrCreate(['match_key'=>'dirty-pink'],['artist'=>'Vinilo Pink Floyd','title'=>'The Wall']);
        return Offer::create($extra+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>'Vinilo Pink Floyd - The Wall','format'=>'vinyl','condition'=>'new','currency'=>'MXN','price'=>30000,'availability'=>'in_stock','checked_at'=>now(),'description'=>'','url'=>$store->url.'/disc','source_metadata'=>['barcode'=>'0696998021211']]);
    }
    private function release(array $extra=[]):array {
        return array_replace(['id'=>101,'title'=>'The Wall','master_id'=>202,'artists'=>[['id'=>45,'name'=>'Pink Floyd']],'formats'=>[['name'=>'Vinyl','qty'=>'2','descriptions'=>['LP','Album']]],'year'=>2016,'country'=>'Chile','labels'=>[['id'=>30,'name'=>'Harvest','catno'=>'SHDW 411']],'identifiers'=>[['type'=>'Barcode','value'=>'0696998021211']],'genres'=>['Rock'],'styles'=>['Progressive Rock']],$extra);
    }
    private function fake(array $releases=[]):void {
        if(!$releases)$releases=[$this->release()];
        $responses=['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>count($releases)],'results'=>array_map(fn($r)=>['id'=>$r['id'],'title'=>'Pink Floyd - '.$r['title']],$releases)]),'api.discogs.com/oauth/identity'=>Http::response(['username'=>'private-user'])];
        foreach($releases as $r)$responses['api.discogs.com/releases/'.$r['id']]=Http::response($r);
        Http::fake($responses);
    }
    private function advance(DiscogsRun $run,int $steps=12):void {
        for($i=0;$i<$steps&&$run->fresh()->status==='running';$i++) {
            $service=app(DiscogsEnrichment::class);
            // Drive one persisted stage at a time without real sleeps or API calls.
            $item=DB::table('discogs_run_items')->where('run_id',$run->id)->where('status','pending')->orderBy('id')->first();if(!$item)break;
            ApiIntegration::where('provider','discogs')->update(['next_request_at'=>null]);
            $method=new \ReflectionMethod($service,'step');$method->invoke($service,$item);
        }
    }
    public function test_integration_is_private_secrets_are_encrypted_and_validation_never_flashes_them():void {
        $this->get('/admin/integraciones')->assertRedirect('/login');
        $this->post('/admin/integraciones/discogs/probar')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->put('/admin/integraciones/discogs',['enabled'=>1,'token'=>$this->token,'requests_per_minute'=>15,'usage_authorized'=>1])->assertSessionHasNoErrors();
        $this->assertNotSame($this->token,DB::table('api_integrations')->value('secret'));
        $this->assertSame($this->token,ApiIntegration::discogs()->secret);
        $this->get('/admin/integraciones')->assertOk()->assertSee('Iniciar catálogo completo')->assertSee('Discogs')->assertDontSee($this->token);
        $this->getJson('/admin/integraciones/estado')->assertOk()->assertDontSee($this->token);
        $this->put('/admin/integraciones/discogs',['enabled'=>1,'token'=>$this->token,'requests_per_minute'=>999,'usage_authorized'=>1])->assertSessionHasErrors('requests_per_minute');
        $this->assertNull(session()->getOldInput('token'));Http::assertNothingSent();
    }
    public function test_api_uses_fixed_origin_token_and_shared_cache_without_repeating_calls():void {
        $this->settings();$this->fake();$client=app(DiscogsClient::class);
        $first=$client->get('/releases/101');$this->assertSame($first,$client->get('/releases/101'));
        Http::assertSentCount(1);Http::assertSent(fn($r)=>$r->url()==='https://api.discogs.com/releases/101'&&str_contains($r->header('Authorization')[0],$this->token));
        $this->assertSame(1,ApiIntegration::discogs()->requests);
        $this->expectException(\RuntimeException::class);$client->get('https://attacker.example');
    }
    public function test_rate_limit_pauses_without_losing_progress_and_rejected_tokens_disable_the_integration():void {
        $s=$this->settings();Http::fake(['api.discogs.com/*'=>Http::response([],429,['Retry-After'=>'180'])]);
        try{app(DiscogsClient::class)->get('/releases/101');$this->fail('Expected pause');}catch(DiscogsWait $e){$this->assertSame(180,$e->seconds);}
        $this->assertTrue(ApiIntegration::discogs()->next_request_at->isFuture());
        try{app(DiscogsClient::class)->get('/releases/102');}catch(DiscogsWait $e){}Http::assertSentCount(1);
        $s->update(['next_request_at'=>null]);Http::swap(new \Illuminate\Http\Client\Factory);Http::fake(['api.discogs.com/*'=>Http::response([],401)]);
        try{app(DiscogsClient::class)->get('/releases/102');}catch(\RuntimeException $e){}
        $this->assertFalse(ApiIntegration::discogs()->enabled);
    }
    public function test_exact_identification_creates_central_entities_without_changing_store_format_price_or_stock():void {
        $this->settings();$offer=$this->offer();$oldAlbum=$offer->album_id;$this->fake();
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        $match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();$offer->refresh();
        $this->assertSame('confirmed',$match->status);$this->assertNotNull($match->catalog_edition_id);$this->assertSame($oldAlbum,$match->original_album_id);
        $this->assertSame('Pink Floyd',$offer->album->artist);$this->assertSame('The Wall',$offer->album->title);
        $this->assertSame('Vinilo Pink Floyd - The Wall',$offer->title);$this->assertSame('vinyl',$offer->format);$this->assertEquals(30000,$offer->price);$this->assertSame('in_stock',$offer->availability);
        $this->assertDatabaseCount('catalog_artists',1);$this->assertDatabaseCount('catalog_albums',1);$this->assertDatabaseCount('catalog_editions',1);
        $this->assertSame(2,(int)DB::table('catalog_editions')->value('disc_count'));$this->assertSame(['Rock'],json_decode(DB::table('catalog_albums')->value('genres'),true));
        $this->assertSame('completed',$run->fresh()->status);$this->assertSame(1,$run->fresh()->processed);
        $this->assertSame(0,app(DiscogsEnrichment::class)->eligible()->count());Http::assertSentCount(2);
        $this->get(\App\Services\AlbumUrl::route([$oldAlbum,'vinyl']))->assertStatus(301);
    }
    public function test_same_barcode_with_multiple_countries_confirms_album_but_not_exact_edition():void {
        $this->settings();$offer=$this->offer();$this->fake([$this->release(),$this->release(['id'=>102,'country'=>'US','year'=>2018])]);
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        $match=DB::table('discogs_identifications')->first();$this->assertSame('confirmed',$match->status);$this->assertNull($match->catalog_edition_id);
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
    }
    public function test_format_disagreement_is_saved_and_never_overwrites_store_format():void {
        $offer=$this->offer();$decision=app(DiscogsMatcher::class)->decide($offer,[$this->release(['formats'=>[['name'=>'CD','qty'=>'2']]])],'barcode',1);
        $this->assertSame('confirmed',$decision['status']);$this->assertFalse($decision['edition_confirmed']);$this->assertTrue($decision['evidence']['format_mismatch']);
        app(CatalogIdentity::class)->confirm($offer,$decision);$this->assertSame('vinyl',$offer->fresh()->format);
    }
    public function test_contradictory_artist_or_volume_is_not_merged_even_with_matching_barcode():void {
        $offer=$this->offer();$matcher=app(DiscogsMatcher::class);
        foreach([$this->release(['artists'=>[['id'=>1,'name'=>'Queen']]]),$this->release(['title'=>'The Wall 2'])] as $release)$this->assertSame('ambiguous',$matcher->decide($offer,[$release],'barcode',1)['status']);
        $this->assertSame('ambiguous',$matcher->decide($offer,[$this->release()],'barcode',8)['status']);
    }
    public function test_sku_internal_is_not_used_as_barcode_and_no_result_remains_local():void {
        $this->settings();$offer=$this->offer(['source_metadata'=>['sku'=>'SHOP-123']]);$before=$offer->album_id;
        $query=app(DiscogsMatcher::class)->query($offer);$this->assertArrayNotHasKey('barcode',$query);$this->assertArrayNotHasKey('catno',$query);
        Http::fake(['api.discogs.com/*'=>Http::response(['pagination'=>['items'=>0],'results'=>[]])]);
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        $this->assertSame('not_found',DB::table('discogs_identifications')->value('status'));$this->assertSame($before,$offer->fresh()->album_id);
        $this->assertSame(0,app(DiscogsEnrichment::class)->eligible()->count());
    }
    public function test_pause_resume_and_daily_pacing_do_not_send_api_calls_when_not_due():void {
        $this->settings();$this->actingAs(User::factory()->create());$offer=$this->offer();
        $this->post('/admin/integraciones/discogs/iniciar',['mode'=>'catalogue','duration_days'=>30])->assertSessionHasNoErrors();$run=DiscogsRun::first();
        $this->post('/admin/integraciones/discogs/recorridos/'.$run->id.'/pause')->assertSessionHasNoErrors();$this->assertSame('paused',$run->fresh()->status);
        $this->assertSame(0,app(DiscogsEnrichment::class)->tick(1));Http::assertNothingSent();
        $this->travel(2)->hours();$this->post('/admin/integraciones/discogs/recorridos/'.$run->id.'/resume');$this->assertSame('running',$run->fresh()->status);$this->assertGreaterThanOrEqual(7200,$run->fresh()->paused_seconds);
        $run->update(['processed'=>1,'total'=>10]);$this->assertSame(0,app(DiscogsEnrichment::class)->tick(1));Http::assertNothingSent();
        $this->post('/admin/integraciones/discogs/recorridos/'.$run->id.'/stop');$this->assertSame('cancelled',$run->fresh()->status);
    }
    public function test_confirmed_association_survives_import_values_and_can_be_reverted_without_reprocessing():void {
        $this->settings();$offer=$this->offer();$original=$offer->album_id;$this->fake();$run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);$offer->refresh();
        $values=['album_id'=>$original,'title'=>$offer->title,'format'=>$offer->format,'source_metadata'=>$offer->source_metadata,'description'=>$offer->description];
        app(CatalogIdentity::class)->preserveOnImport($offer,$values);$this->assertSame($offer->album_id,$values['album_id']);
        $this->actingAs(User::factory()->create())->get('/admin/integraciones/discogs/publicaciones/'.$offer->id)->assertOk()->assertSee('Progressive Rock')->assertSee('Data provided by Discogs.');
        $this->post('/admin/integraciones/discogs/publicaciones/'.$offer->id.'/revertir')->assertSessionHasNoErrors();$this->assertSame($original,$offer->fresh()->album_id);
        $this->assertSame('reverted',DB::table('discogs_identifications')->value('status'));$this->assertSame(0,app(DiscogsEnrichment::class)->eligible()->count());
    }
    public function test_manual_classification_is_not_overwritten_and_changed_source_is_flagged():void {
        $this->settings();$manual=$this->offer(['reviewed'=>true]);$original=$manual->album_id;$this->fake();$run=app(DiscogsEnrichment::class)->start([$manual->id]);$this->advance($run);$this->assertSame($original,$manual->fresh()->album_id);
        $offer=$this->offer();$run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);$offer->refresh();
        $values=['title'=>'Queen - Jazz','format'=>'vinyl','source_metadata'=>[],'album_id'=>$original];app(CatalogIdentity::class)->preserveOnImport($offer,$values);
        $this->assertSame('changed',DB::table('discogs_identifications')->where('offer_id',$offer->id)->value('status'));
    }
    public function test_worker_finishes_a_selection_and_reuses_identifiers_across_stores_without_extra_requests():void {
        $this->settings();$one=$this->offer();$two=$this->offer(['source_metadata'=>['barcode'=>'696998021211']]);
        $client=\Mockery::mock(DiscogsClient::class);
        $client->shouldReceive('get')->once()->with('/database/search',\Mockery::any())->andReturn(['pagination'=>['items'=>1],'results'=>[['id'=>101]]]);
        $client->shouldReceive('get')->once()->with('/releases/101')->andReturn($this->release());
        $this->app->instance(DiscogsClient::class,$client);
        $run=app(DiscogsEnrichment::class)->start([$one->id,$two->id]);
        $this->assertSame(2,app(DiscogsEnrichment::class)->tick(2));
        $this->assertSame('completed',$run->fresh()->status);$this->assertDatabaseCount('discogs_identifications',2);
        $this->assertDatabaseCount('catalog_artists',1);$this->assertDatabaseCount('catalog_albums',1);$this->assertDatabaseCount('catalog_editions',1);
        $this->assertSame($one->fresh()->album_id,$two->fresh()->album_id);
        $this->get('/')->assertOk()->assertDontSee('Data provided by Discogs');
        $response=$this->get('/?q=Pink+Floyd')->assertOk()->assertSee('Data provided by Discogs');
        $dom=new \DOMDocument();@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(0,$xpath->query('//a//a')->length);
    }
    public function test_explicit_edition_year_or_label_disagreement_prevents_exact_edition_confirmation():void {
        $offer=$this->offer(['source_metadata'=>['barcode'=>'0696998021211','edition_year'=>1999,'label'=>'Different Label']]);
        $decision=app(DiscogsMatcher::class)->decide($offer,[$this->release()],'barcode',1);
        $this->assertSame('confirmed',$decision['status']);$this->assertFalse($decision['edition_confirmed']);
        $this->assertContains('Año de edición distinto',$decision['evidence']['edition_conflicts']);
        $this->assertContains('Sello distinto',$decision['evidence']['edition_conflicts']);
    }
    public function test_pending_format_can_be_identified_but_is_never_published_or_replaced_from_discogs():void {
        $this->settings();$offer=$this->offer(['format'=>'unknown']);$this->fake();
        $run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->assertSame(1,$run->total);$this->advance($run);
        $this->assertSame('confirmed',DB::table('discogs_identifications')->value('status'));$this->assertSame('unknown',$offer->fresh()->format);
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);$this->assertFalse($offer->fresh()->isPublished());$this->assertNull(DB::table('discogs_identifications')->value('catalog_edition_id'));
    }
    public function test_run_selection_is_bounded_and_processed_items_are_skipped_in_future_runs():void {
        $this->settings();$offer=$this->offer();$this->fake();$run=app(DiscogsEnrichment::class)->start([$offer->id]);$this->advance($run);
        $again=app(DiscogsEnrichment::class)->start([$offer->id]);$this->assertSame(0,$again->total);$this->assertSame('completed',$again->status);
        $this->actingAs(User::factory()->create());$this->post('/admin/integraciones/discogs/iniciar',['mode'=>'selection','ids'=>array_fill(0,101,$offer->id)])->assertSessionHasErrors('ids');
        Http::assertSentCount(2);
    }
    public function test_temporary_connection_errors_retry_with_backoff_then_finish_as_error_without_reclassifying():void {
        $this->settings();$offer=$this->offer();$before=$offer->album_id;
        $client=\Mockery::mock(DiscogsClient::class);$client->shouldReceive('get')->times(5)->andThrow(new \RuntimeException('Temporary network failure'));
        $this->app->instance(DiscogsClient::class,$client);$run=app(DiscogsEnrichment::class)->start([$offer->id]);
        for($i=0;$i<5;$i++){app(DiscogsEnrichment::class)->tick(1);$this->travel(2)->hours();}
        $this->assertSame('error',DB::table('discogs_identifications')->value('status'));$this->assertSame($before,$offer->fresh()->album_id);$this->assertSame('completed',$run->fresh()->status);
    }
    public function test_direct_browser_processing_only_advances_selected_discs_without_cron_or_resuming_the_background_run():void {
        $this->settings();$selected=$this->offer();$other=$this->offer(['title'=>'Queen - Jazz']);
        $background=app(DiscogsEnrichment::class)->start(null,30);$background->update(['status'=>'paused','paused_at'=>now()]);
        $client=\Mockery::mock(DiscogsClient::class);
        $client->shouldReceive('get')->once()->with('/database/search',\Mockery::any())->andReturn(['pagination'=>['items'=>1],'results'=>[['id'=>101]]]);
        $client->shouldReceive('get')->once()->with('/releases/101')->andReturn($this->release());$this->app->instance(DiscogsClient::class,$client);
        $this->actingAs(User::factory()->create());
        $start=$this->postJson('/admin/integraciones/discogs/directo',['ids'=>[$selected->id]])->assertOk()->assertJsonPath('total',1)->assertJsonPath('processed',0);
        $id=$start->json('id');$this->assertSame('manual',DiscogsRun::find($id)->mode);
        for($i=0;$i<3;$i++)$result=$this->postJson('/admin/integraciones/discogs/directo/'.$id.'/avanzar')->assertOk();
        $result->assertJsonPath('status','completed')->assertJsonPath('processed',1)->assertJsonPath('results.0.offer_id',$selected->id);
        $this->assertSame('paused',$background->fresh()->status);$this->assertSame(0,$background->fresh()->processed);
        $this->assertDatabaseMissing('discogs_identifications',['offer_id'=>$other->id]);
        $this->postJson('/admin/integraciones/discogs/directo/'.$id.'/avanzar')->assertOk()->assertJsonPath('processed',1);
        $this->postJson('/admin/integraciones/discogs/directo',['ids'=>[$selected->id]])->assertOk()->assertJsonPath('total',0)->assertJsonPath('status','completed');
    }
    public function test_direct_analysis_is_private_bounded_and_cannot_be_used_to_drain_the_general_catalogue():void {
        $this->settings();$offer=$this->offer();$background=app(DiscogsEnrichment::class)->start(null,30);
        $this->postJson('/admin/integraciones/discogs/directo',['ids'=>[$offer->id]])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->postJson('/admin/integraciones/discogs/directo',['ids'=>array_fill(0,101,$offer->id)])->assertUnprocessable();
        $this->postJson('/admin/integraciones/discogs/directo/'.$background->id.'/avanzar')->assertNotFound();
        $this->getJson('/admin/integraciones/discogs/directo/'.$background->id)->assertNotFound();
        Http::assertNothingSent();
    }
    public function test_manual_run_pauses_resumes_and_honors_rate_limits_and_the_shared_worker_lock():void {
        $setting=$this->settings();$offer=$this->offer();$run=app(DiscogsEnrichment::class)->startDirect([$offer->id]);
        $this->actingAs(User::factory()->create());
        $setting->update(['next_request_at'=>now()->addSeconds(90)]);
        $this->postJson('/admin/integraciones/discogs/directo/'.$run->id.'/avanzar')->assertOk()->assertJsonPath('processed',0)->assertJsonPath('retry_after',90);
        $this->postJson('/admin/integraciones/discogs/recorridos/'.$run->id.'/pause')->assertOk()->assertJsonPath('status','paused');
        $this->postJson('/admin/integraciones/discogs/directo/'.$run->id.'/avanzar')->assertJsonPath('status','paused');
        $this->postJson('/admin/integraciones/discogs/recorridos/'.$run->id.'/resume')->assertJsonPath('status','running');
        $file=fopen(storage_path('framework/discogs-worker.lock'),'c');flock($file,LOCK_EX|LOCK_NB);
        try{$this->postJson('/admin/integraciones/discogs/directo/'.$run->id.'/avanzar')->assertOk()->assertJsonPath('busy',true);}finally{flock($file,LOCK_UN);fclose($file);}
        $this->getJson('/admin/integraciones/discogs/directo/'.$run->id)->assertOk()->assertDontSee($this->token);
        Http::assertNothingSent();
    }
    public function test_cron_continues_a_partially_processed_artist_run_after_resume():void {
        $this->settings();
        $first=$this->offer();
        $second=$this->offer();
        $this->fakeArtistReferences();
        $run=app(\App\Services\DiscogsArtistRuns::class)->start('Pink Floyd');
        $this->advance($run,3);
        $this->assertSame(1,$run->fresh()->processed);
        $run->update(['status'=>'paused']);
        $service=app(DiscogsEnrichment::class);
        $this->assertSame(0,$service->tick(1));
        $run->update(['status'=>'running']);
        $this->travel(1)->minutes();
        $this->assertSame(1,$service->tick(2));
        $this->assertSame('completed',$run->fresh()->status);
        $this->assertSame(['Rock'],$first->fresh()->discogs_genres);
        $this->assertSame(['Rock'],$second->fresh()->discogs_genres);
    }
    public function test_the_scheduled_worker_never_processes_a_browser_only_selection():void {
        $this->settings();$offer=$this->offer();$run=app(DiscogsEnrichment::class)->startDirect([$offer->id]);
        $this->assertSame(0,app(DiscogsEnrichment::class)->tick(1));
        $this->assertSame(0,$run->fresh()->processed);Http::assertNothingSent();
        $this->actingAs(User::factory()->create())->get('/admin/integraciones/discogs/publicaciones/'.$offer->id)->assertOk()->assertSee('Analizar este disco ahora')->assertSee('data-discogs-search-form',false);
    }
}
