<?php
namespace Tests\Feature;

use App\Models\{Album, Offer, Store};
use App\Services\CatalogDiscovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArtistSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private function artist(string $name, array $attributes = [], array $storeAttributes = []): Offer
    {
        $store=Store::create($storeAttributes+['name'=>'Shop '.Store::count(),'url'=>'https://shop'.Store::count().'.example','platform'=>'shopify','active'=>true]);
        $album=Album::create(['artist'=>$name,'title'=>'Record '.Album::count(),'match_key'=>uniqid()]);
        return Offer::create($attributes+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>$name.' - Record','price'=>12000,'format'=>'cd','condition'=>'new','currency'=>'MXN','availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/record']);
    }

    public function test_suggests_only_catalogue_artists_and_prioritizes_exact_then_prefix_matches(): void
    {
        $this->artist('Pink Floyd'); $this->artist('Pink'); $this->artist('Pimpinela');
        $this->artist('Queen');
        Album::create(['artist'=>'Pink Inventado','title'=>'No offers','match_key'=>'empty']);
        $this->getJson('/buscar/artistas?q=pin')->assertOk()->assertExactJson(['items'=>[['name'=>'Pink'],['name'=>'Pink Floyd'],['name'=>'Pimpinela']]])->assertHeader('X-Robots-Tag','noindex, nofollow');
        $this->getJson('/buscar/artistas?q=Pink')->assertJsonPath('items.0.name','Pink');
        $this->getJson('/buscar/artistas?q=nonexistent')->assertExactJson(['items'=>[]]);
    }

    public function test_aliases_are_not_repeated_and_search_ignores_case_and_accents(): void
    {
        $this->artist('Pínk Floyd'); $this->artist('PINK FLOYD'); $this->artist('pink floyd');
        $this->getJson('/buscar/artistas?q=%20p%C3%ADN%20')->assertOk()->assertJsonCount(1,'items');
        $this->getJson('/buscar/artistas?q=PINK')->assertJsonCount(1,'items');
    }

    public function test_private_inactive_missing_stale_and_excluded_names_are_not_suggested_even_from_a_warm_index(): void
    {
        $keep=$this->artist('Pink'); $gone=$this->artist('Pink Old');
        app(CatalogDiscovery::class)->artists();
        $gone->update(['availability'=>'out_of_stock']);
        $this->artist('Pink Hidden',[],['portal_limited'=>true,'catalog_visibility_percent'=>0]);
        $this->artist('Pink Inactive',[],['active'=>false]);
        $this->artist('Pink Missing',['missing_since'=>now()]);
        $this->artist('Pink Excluded',['excluded_reason'=>'Not music']);
        $this->artist('Pink Stale',['checked_at'=>now()->subDays(8)]);
        $this->getJson('/buscar/artistas?q=pin')->assertExactJson(['items'=>[['name'=>$keep->album->artist]]]);
    }

    public function test_context_filters_limit_suggestions_to_available_store_format_and_condition(): void
    {
        $vinyl=$this->artist('Pink Floyd',['format'=>'vinyl','condition'=>'used']);
        $this->artist('Pink',['format'=>'cd','condition'=>'new']);
        $this->getJson('/buscar/artistas?q=pin&format=vinyl&condition=used&store_id='.$vinyl->store_id)->assertExactJson(['items'=>[['name'=>'Pink Floyd']]]);
        $this->getJson('/buscar/artistas?q=pin&format=cd&store_id='.$vinyl->store_id)->assertExactJson(['items'=>[]]);
        $this->getJson('/buscar/artistas?q=pin&store_id=9999')->assertExactJson(['items'=>[]]);
    }

    public function test_bounded_results_and_invalid_or_short_queries_do_not_dump_the_artist_index(): void
    {
        for($i=0;$i<12;$i++)$this->artist('Pink '.$i);
        $this->getJson('/buscar/artistas?q=pin')->assertOk()->assertJsonCount(8,'items');
        foreach(['','?q=p','?q=%25_%25'] as $query)$this->getJson('/buscar/artistas'.$query)->assertOk()->assertExactJson(['items'=>[]]);
        $this->getJson('/buscar/artistas?q='.str_repeat('p',151))->assertUnprocessable();
        $this->getJson('/buscar/artistas?q[]=pin')->assertUnprocessable();
        $this->getJson('/buscar/artistas?q=pin&format=dvd')->assertUnprocessable();
    }

    public function test_public_search_inputs_load_the_widget_without_changing_regular_form_search(): void
    {
        $offer=$this->artist('Pink Floyd');
        $this->get('/?q=Pink&format=cd&condition=new')->assertOk()->assertSee('artist-autocomplete.js')->assertSee('data-artist-autocomplete=',false)->assertViewHas('publications',fn($p)=>$p->total()===1);
        $this->get(app(CatalogDiscovery::class)->storePath($offer->store))->assertOk()->assertSee('data-artist-store="'.$offer->store_id.'"',false);
        $this->get('/descuentos')->assertOk()->assertSee('data-artist-autocomplete=',false);
    }
}
