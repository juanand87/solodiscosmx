<?php

namespace Tests\Feature;

use App\Jobs\ScrapeStore;
use App\Models\{Offer, ScrapeRun, Store};
use App\Services\{CatalogImporter, MixupCatalog, ScrapeDispatcher, StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\{RequestException, Response};
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MixupRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function setupRun(): array
    {
        $store=Store::create(['name'=>'Mixup','platform'=>'mixup','url'=>MixupCatalog::URL,'currency'=>'MXN','next_page'=>12,'cycle_started_at'=>now()->subMinutes(2),'logo_checked_at'=>now()]);
        $cursor=['total'=>1,'queue'=>[['low'=>0,'high'=>25000,'offset'=>0,'total'=>1]]];
        $state=['mixup_policy_version'=>MixupCatalog::POLICY_VERSION,'mixup_cursor'=>$cursor,'mixup_collection'=>0,'mixup_page'=>12,'mixup_ids'=>['previous'=>true],'ignored_unavailable'=>4];
        $run=ScrapeRun::create(['store_id'=>$store->id,'status'=>'queued','started_at'=>now()->subMinutes(2),'imported'=>789,'continuation_state'=>$state]);
        return [$store,$run,$state];
    }

    private function error(int $status): RequestException
    {
        return new RequestException(new Response(new \GuzzleHttp\Psr7\Response($status,[],'Server error')));
    }

    public function test_http_500_retries_the_saved_batch_with_delays_and_stops_after_three_retries(): void
    {
        Queue::fake();$this->freezeTime();
        [$store,$run,$state]=$this->setupRun();
        $offer=Offer::create(['store_id'=>$store->id,'external_id'=>'previous','title'=>'Existing','currency'=>'MXN','format'=>'cd','availability'=>'in_stock','url'=>MixupCatalog::URL.'/old/p','checked_at'=>now()->subDay()]);
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->withArgs(fn($base,$path,$query,$retry)=>$retry===false && $query['page']===1)->times(4)->andThrow($this->error(500));
        $this->app->instance(StoreClient::class,$client);
        foreach([1=>1,2=>3,3=>10] as $attempt=>$delay){
            (new ScrapeStore($run->id))->handle(app(CatalogImporter::class));
            $fresh=$run->fresh();
            $this->assertSame('queued',$fresh->status);$this->assertSame(789,$fresh->imported);
            $this->assertSame($state['mixup_cursor'],$fresh->continuation_state['mixup_cursor']);
            $this->assertSame($state['mixup_ids'],$fresh->continuation_state['mixup_ids']);
            $this->assertSame($attempt,$fresh->continuation_state['mixup_retries']);
            $this->assertEquals(12,$store->fresh()->next_page);
            Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->runId===$run->id && $job->delay->equalTo(now()->addMinutes($delay)));
        }
        (new ScrapeStore($run->id))->handle(app(CatalogImporter::class));
        $this->assertSame('failed',$run->fresh()->status);
        $this->assertStringContainsString('Se agotaron 3 reintentos',$run->fresh()->message);
        Queue::assertPushed(ScrapeStore::class,3);
        $this->assertNull($offer->fresh()->missing_since);$this->assertSame('in_stock',$offer->fresh()->availability);
        $this->assertDatabaseCount('offer_observations',0);
    }

    public function test_successful_retry_advances_the_cursor_and_resets_retry_delay(): void
    {
        [$store,$run,$state]=$this->setupRun();$state['mixup_retries']=2;$run->update(['continuation_state'=>$state]);
        $connector=\Mockery::mock(MixupCatalog::class);
        $connector->shouldReceive('page')->with($store->url,0,12,$state['mixup_cursor'])->once()->andReturn([
            'products'=>[],'total'=>1,'has_next'=>true,'category'=>'CD','cursor'=>['total'=>1,'queue'=>[['low'=>0,'high'=>25000,'offset'=>100,'total'=>200]]],
        ]);
        $this->app->instance(MixupCatalog::class,$connector);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('queued',$run->fresh()->status);$this->assertSame(789,$run->fresh()->imported);
        $this->assertArrayNotHasKey('mixup_retries',$run->fresh()->continuation_state);
        $this->assertSame(100,$run->fresh()->continuation_state['mixup_cursor']['queue'][0]['offset']);
        $this->assertEquals(13,$store->fresh()->next_page);
    }

    public function test_extract_resumes_a_legacy_failed_500_run_without_creating_a_new_run(): void
    {
        Queue::fake();[$store,$run,$state]=$this->setupRun();
        $run->update(['status'=>'failed','message'=>'HTTP request returned status code 500: Internal Server Error','finished_at'=>now()]);
        $this->assertTrue(app(ScrapeDispatcher::class)->dispatch($store));
        $this->assertDatabaseCount('scrape_runs',1);$this->assertSame('queued',$run->fresh()->status);
        $this->assertSame(789,$run->fresh()->imported);$this->assertNull($run->fresh()->finished_at);
        $this->assertSame($state,$run->fresh()->continuation_state);$this->assertEquals(12,$store->fresh()->next_page);
        Queue::assertPushed(ScrapeStore::class,fn($job)=>$job->runId===$run->id);
        $this->assertFalse(app(ScrapeDispatcher::class)->dispatch($store));
        Queue::assertPushed(ScrapeStore::class,1);
    }

    public function test_validation_failures_are_not_automatically_retried_or_resumed(): void
    {
        Queue::fake();[$store,$run]=$this->setupRun();
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andReturn(['recordsFiltered'=>900]);$this->app->instance(StoreClient::class,$client);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('failed',$run->fresh()->status);$this->assertStringContainsString('Cambió el total',$run->fresh()->message);
        $this->assertTrue(app(ScrapeDispatcher::class)->dispatch($store));
        $this->assertDatabaseCount('scrape_runs',2);$this->assertSame('failed',$run->fresh()->status);
    }

    public function test_both_transport_error_messages_and_connections_are_classified_without_retrying_403(): void
    {
        foreach([408,429,500,502,503,504] as $code){
            $this->assertTrue(MixupCatalog::isTransientError($this->error($code)));
            $this->assertTrue(MixupCatalog::isTransientError('La tienda respondió HTTP '.$code.'. Puedes reintentar después.'));
        }
        $this->assertTrue(MixupCatalog::isTransientError(new \Illuminate\Http\Client\ConnectionException('Timeout')));
        $this->assertTrue(MixupCatalog::isTransientError(new \RuntimeException('Error de conexión cURL: timeout')));
        $this->assertFalse(MixupCatalog::isTransientError($this->error(403)));
        $this->assertFalse(MixupCatalog::isTransientError('Cambió el total de un rango de Mixup.'));
    }

    public function test_http_403_is_not_wrapped_as_a_temporary_error(): void
    {
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->andThrow($this->error(403));
        $this->expectException(RequestException::class);
        (new MixupCatalog($client))->page(MixupCatalog::URL,0,1);
    }
}
