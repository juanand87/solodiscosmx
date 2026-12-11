<?php
namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Store,ScrapeRun};
use App\Jobs\ScrapeStore;
use App\Services\CatalogImporter;
use Tests\TestCase;

class QueueDrainTest extends TestCase {
    use RefreshDatabase;
    public function test_actual_database_queue_is_processed_without_contacting_an_external_store(): void {
        config(['queue.default'=>'database']);
        $store=Store::create(['name'=>'Shop','url'=>'https://shop.example','platform'=>'shopify','currency'=>'MXN']);
        $run=ScrapeRun::create(['store_id'=>$store->id,'status'=>'queued']);
        $importer=\Mockery::mock(CatalogImporter::class);
        $importer->shouldReceive('run')->once()->andReturnUsing(fn($current)=>$current->update(['status'=>'success','finished_at'=>now()]));
        $this->app->instance(CatalogImporter::class,$importer);
        Queue::connection('database')->push(new ScrapeStore($run->id));
        $this->artisan('queue:drain',['--seconds'=>'1'])->assertSuccessful();
        $this->assertSame('success',$run->fresh()->status);$this->assertDatabaseCount('jobs',0);
    }
    public function test_worker_processes_continuation_batches_without_waiting_for_another_cron(): void {
        config(['queue.default'=>'database']);
        $store=Store::create(['name'=>'Tocadiscos','url'=>'https://tocadiscos.cl','platform'=>'woocommerce','currency'=>'MXN']);
        $run=ScrapeRun::create(['store_id'=>$store->id,'status'=>'queued']);$calls=0;
        $importer=\Mockery::mock(CatalogImporter::class);
        $importer->shouldReceive('run')->times(3)->andReturnUsing(function($current)use(&$calls){
            $calls++;$current->update(['status'=>$calls<3?'queued':'success','current_page'=>850+$calls,'imported'=>$calls*10,'finished_at'=>$calls===3?now():null]);
        });
        $this->app->instance(CatalogImporter::class,$importer);
        Queue::connection('database')->push(new ScrapeStore($run->id));
        $this->artisan('queue:drain',['--seconds'=>'3'])->assertSuccessful();
        $this->assertSame(3,$calls);$this->assertSame('success',$run->fresh()->status);
        $this->assertSame(853,$run->fresh()->current_page);$this->assertDatabaseCount('jobs',0);
    }

    public function test_worker_uses_bounded_runtime_and_releases_its_lock(): void {
        $calls=[];
        Artisan::command('queue:work {--stop-when-empty} {--max-time=} {--sleep=} {--tries=} {--timeout=} {--memory=}',function()use(&$calls){$calls[]=$this->options();return 0;});
        $this->artisan('queue:drain')->assertSuccessful();
        $this->artisan('queue:drain',['--seconds'=>'75'])->assertSuccessful();
        $this->assertCount(2,$calls);$this->assertFalse($calls[0]['stop-when-empty']);
        $this->assertSame(50,$calls[0]['max-time']);$this->assertSame(75,$calls[1]['max-time']);
        $this->assertSame(1800,$calls[0]['timeout']);$this->assertSame(384,$calls[0]['memory']);
    }
    public function test_php_limit_is_raised_and_worker_has_headroom_before_the_hard_limit(): void {
        $original=ini_get('memory_limit');$captured=[];
        Artisan::command('queue:work {--stop-when-empty} {--max-time=} {--sleep=} {--tries=} {--timeout=} {--memory=}',function()use(&$captured){$captured=['php'=>ini_get('memory_limit'),'worker'=>$this->option('memory')];return 0;});
        try {
            ini_set('memory_limit','128M');
            $this->artisan('queue:drain')->assertSuccessful();
            $this->assertSame('512M',$captured['php']);$this->assertSame(384,$captured['worker']);
            $this->artisan('queue:drain',['--memory'=>'768'])->assertSuccessful();
            $this->assertSame('768M',$captured['php']);$this->assertSame(576,$captured['worker']);
            ini_set('memory_limit','-1');$this->artisan('queue:drain')->assertSuccessful();$this->assertSame('-1',$captured['php']);
        } finally {ini_set('memory_limit',$original);}
    }
    public function test_concurrent_worker_skips_processing_without_waiting(): void {
        $calls=0;
        Artisan::command('queue:work',function()use(&$calls){$calls++;return 0;});
        $lock=fopen(storage_path('framework/queue-worker.lock'),'c');$this->assertTrue(flock($lock,LOCK_EX|LOCK_NB));
        try {$this->artisan('queue:drain')->expectsOutput('Ya hay un trabajador procesando la cola.')->assertSuccessful();$this->assertSame(0,$calls);}
        finally {flock($lock,LOCK_UN);fclose($lock);}
    }
    public function test_invalid_duration_does_not_start_a_worker(): void {
        foreach(['0','-1','3601','invalid'] as $value)$this->artisan('queue:drain',['--seconds'=>$value])->assertFailed();
        foreach(['0','-1','127','2049','invalid'] as $value)$this->artisan('queue:drain',['--memory'=>$value])->assertFailed();
    }
    public function test_start_confirmation_is_written_by_the_worker_and_tokens_are_validated(): void {
        Artisan::command('queue:work {--stop-when-empty} {--max-time=} {--sleep=} {--tries=} {--timeout=} {--memory=}',fn()=>0);
        $token=str_repeat('a',32);
        $this->artisan('queue:drain',['--started-token'=>$token])->assertSuccessful();
        $state=json_decode(file_get_contents(storage_path('framework/queue-worker-start.json')),true);
        $this->assertSame($token,$state['token']);$this->assertNotEmpty($state['started_at']);
        $this->artisan('queue:drain',['--started-token'=>'../not-valid'])->assertFailed();
    }

    public function test_actual_database_queue_waits_for_a_delayed_emma_continuation(): void {
        config(['queue.default'=>'database']);
        $store=Store::create(['name'=>'Emma','url'=>'https://emmarecordstore.com','platform'=>'shopify','currency'=>'MXN']);
        $run=ScrapeRun::create(['store_id'=>$store->id,'status'=>'queued']);$calls=0;
        $importer=\Mockery::mock(CatalogImporter::class);
        $importer->shouldReceive('run')->twice()->andReturnUsing(function($current)use(&$calls){
            $calls++;
            $current->update(['status'=>$calls===1?'queued':'success','continuation_state'=>['emma_phase'=>$calls,'musiclab_retry_after'=>1],'finished_at'=>$calls===2?now():null]);
        });
        $this->app->instance(CatalogImporter::class,$importer);
        Queue::connection('database')->push(new ScrapeStore($run->id));
        $this->artisan('queue:drain',['--seconds'=>'3'])->assertSuccessful();
        $this->assertSame(2,$calls);$this->assertSame('success',$run->fresh()->status);$this->assertDatabaseCount('jobs',0);
    }
}
