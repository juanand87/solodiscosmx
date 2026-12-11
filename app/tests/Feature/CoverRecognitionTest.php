<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Support\CoverImageFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use App\Models\{Album,Store,Offer,CoverScan,CoverMatch,CoverFingerprint};
use App\Services\{CoverCandidates,CoverImages,CoverScanner,CoverScanDispatcher,StoreClient,ProductNormalizer,PerceptualHash};

class CoverRecognitionTest extends TestCase {
    use RefreshDatabase,CoverImageFixtures;
    private string $thumbs;
    protected function setUp(): void {
        parent::setUp();$this->thumbs=sys_get_temp_dir().'/solodiscos-recognition-'.bin2hex(random_bytes(6));
        config(['covers.thumbnail_directory'=>$this->thumbs,'covers.download_pause_us'=>0]);
    }
    protected function tearDown(): void {
        foreach(glob($this->thumbs.'/*.jpg')?:[] as $file)unlink($file);
        if(is_dir($this->thumbs))rmdir($this->thumbs);parent::tearDown();
    }
    public function test_edition_metadata_is_ignored_but_real_title_numbers_remain(): void {
        $c=app(CoverCandidates::class);
        foreach(['Awake','Awake [1994] Ed. EUR','Awake (Ed. 1994 CL)','AWAKE (LTD. EDITION)','Awake (Clear Wax)'] as $title)$this->assertSame('awake',$c->titleKey($title));
        $this->assertSame($c->titleKey('Black Clouds & Silver Linings'),$c->titleKey('Black Clouds and Silver Linings'));
        $this->assertTrue($c->numericConflict('25','30'));
        $this->assertTrue($c->numericConflict('Volume 1 (Ed. 2009 AR)','Volume 2 (Ed. 2009 AR)'));
        $this->assertSame('1989',$c->titleKey('1989'));$this->assertSame('ed-wood',$c->titleKey('Ed Wood'));
        $this->assertSame($c->artistKey('Dream Theater'),$c->artistKey('Vinilo Dream Theater'));
        $this->assertNotSame($c->artistKey('LP'),$c->artistKey('Dream Theater'));
    }
    public function test_new_aliases_produce_review_proposals_without_merging_or_crossing_formats(): void {
        $store=Store::create(['name'=>'Tienda','url'=>'https://example.test','platform'=>'woocommerce','currency'=>'MXN']);
        $client=\Mockery::mock(StoreClient::class);$offers=[];
        foreach([['Dream Theater','Awake','cd'],['Dream Theater','Awake [1994] Ed. EUR','cd'],['Dream Theater','Awake','vinyl'],['Vinilo Dream Theater','AWAKE (LTD. EDITION)','vinyl']] as $i=>[$artist,$title,$format]) {
            $album=Album::firstOrCreate(['match_key'=>app(ProductNormalizer::class)->key($artist,$title)],['artist'=>$artist,'title'=>$title]);
            $image='https://cdn.example/'.$i.'.png';$client->shouldReceive('imageBytes')->with($image)->once()->andReturn($this->coverBytes());
            $offers[]=Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>(string)$i,'title'=>$title,'format'=>$format,'condition'=>'new','availability'=>'in_stock','price'=>19990,'currency'=>'MXN','checked_at'=>now(),'url'=>'https://example.test/'.$i,'image'=>$image]);
        }
        $this->app->instance(StoreClient::class,$client);$before=array_map(fn($o)=>$o->album_id,$offers);
        $scan=CoverScan::create(['image_limit'=>25]);app(CoverScanner::class)->run($scan);
        $this->assertSame('success',$scan->fresh()->status);$this->assertDatabaseCount('cover_matches',2);
        foreach(CoverMatch::with(['leftOffer','rightOffer'])->get() as $match) {
            $this->assertSame('pending',$match->status);$this->assertSame($match->leftOffer->format,$match->rightOffer->format);
        }
        $this->assertSame($before,array_map(fn($o)=>$o->fresh()->album_id,$offers));
    }
    public function test_failed_download_is_retried_after_one_hour_while_valid_cover_is_reused(): void {
        $url='https://cdn.example/retry.png';$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('imageBytes')->with($url)->once()->andReturn($this->coverBytes());$this->app->instance(StoreClient::class,$client);
        $fp=CoverFingerprint::create(['url'=>$url,'url_hash'=>hash('sha256',$url),'algorithm'=>PerceptualHash::VERSION,'status'=>'failed','checked_at'=>now()]);
        $images=app(CoverImages::class);$this->assertSame($fp->id,$images->fetch($url)->id);
        $fp->update(['checked_at'=>now()->subHours(2)]);$this->assertNull($images->cached($url));
        $retried=$images->fetch($url);$this->assertSame($fp->id,$retried->id);$this->assertSame('ready',$retried->status);
        $retried->update(['checked_at'=>now()->subDays(2)]);$this->assertSame('ready',$images->fetch($url)->status);
    }
    public function test_targeted_scan_can_queue_without_replacing_global_plan_or_duplicating_scope(): void {
        Queue::fake();$global=CoverScan::create(['status'=>'running','image_limit'=>25,'batch_cursor'=>7]);
        $dispatcher=app(CoverScanDispatcher::class);$target=$dispatcher->start(' Dream Theater ',25);
        $this->assertNotNull($target);$this->assertSame('Dream Theater',$target->artist);
        $this->assertNull($dispatcher->start('dream theater',25));$this->assertNull($dispatcher->start(null,25));
        $this->assertSame(7,$global->fresh()->batch_cursor);$this->assertSame('running',$global->fresh()->status);
        Queue::assertPushed(\App\Jobs\ScanCovers::class,1);
    }
}
