<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\{Store,User};
use App\Services\{StoreClient,StoreConditions};
class StoreLogoUploadTest extends TestCase {
    use RefreshDatabase;
    protected function setUp():void {
        parent::setUp();Storage::fake('local');config(['app.url'=>'https://www.solodiscos.cl']);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);$this->app->instance(StoreClient::class,$client);
    }
    private function data(array $extra=[]):array {return $extra+['name'=>'Mi tienda','url'=>'https://shop.example','platform'=>'woocommerce','currency'=>'MXN','default_condition'=>'unknown','interval_hours'=>48,'active'=>1];}
    private function png():UploadedFile {
        $image=imagecreatetruecolor(1200,300);imagealphablending($image,false);imagesavealpha($image,true);imagefill($image,0,0,imagecolorallocatealpha($image,255,255,255,127));
        imagefilledrectangle($image,20,20,300,200,imagecolorallocatealpha($image,20,80,40,0));
        ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        return UploadedFile::fake()->createWithContent('logo.png',$bytes.'<?php echo "UPLOAD-PAYLOAD";');
    }
    public function test_admin_can_upload_logo_on_creation_and_public_image_preserves_transparency():void {
        $this->actingAs(User::factory()->create());$this->post(route('stores.store'),$this->data(['logo_file'=>$this->png()]))->assertSessionHasNoErrors()->assertRedirect();
        $store=Store::firstOrFail();$this->assertMatchesRegularExpression('~^https://www\.solodiscos\.cl/logos/tiendas/[a-f0-9]{32}\.png$~',$store->logo_url);$this->assertNotNull($store->logo_checked_at);
        $files=Storage::disk('local')->allFiles('store-logos');$this->assertCount(1,$files);$bytes=Storage::disk('local')->get($files[0]);$this->assertStringNotContainsString('UPLOAD-PAYLOAD',$bytes);
        $size=getimagesizefromstring($bytes);$this->assertSame(600,$size[0]);$this->assertSame(150,$size[1]);$image=imagecreatefromstring($bytes);$this->assertSame(127,(imagecolorat($image,599,149)>>24)&127);imagedestroy($image);
        $this->get($store->logo_url)->assertOk()->assertHeader('Content-Type','image/png')->assertHeader('X-Content-Type-Options','nosniff')->assertHeaderMissing('X-Robots-Tag');
        $this->get(route('stores.edit',$store))->assertOk()->assertSee('multipart/form-data',false)->assertSee('name="logo_file"',false);
    }
    public function test_uploaded_file_takes_precedence_and_saving_without_a_file_retains_the_logo():void {
        $this->actingAs(User::factory()->create());$store=Store::create($this->data(['logo_url'=>'https://shop.example/old.png']));
        $this->put(route('stores.update',$store),$this->data(['logo_url'=>'not a URL','logo_file'=>UploadedFile::fake()->image('logo.jpg',300,150)]))->assertSessionHasNoErrors();
        $url=$store->fresh()->logo_url;$this->assertStringContainsString('/logos/tiendas/',$url);
        $this->put(route('stores.update',$store),$this->data(['logo_url'=>$url]))->assertSessionHasNoErrors();$this->assertSame($url,$store->fresh()->logo_url);
        $this->put(route('stores.update',$store),$this->data(['logo_url'=>'https://shop.example/other.png']))->assertSessionHasNoErrors();$this->assertSame('https://shop.example/other.png',$store->fresh()->logo_url);
    }
    public function test_invalid_types_size_and_dimensions_do_not_replace_the_existing_logo():void {
        $this->actingAs(User::factory()->create());$store=Store::create($this->data(['logo_url'=>'https://shop.example/old.png']));
        foreach([UploadedFile::fake()->createWithContent('logo.svg','<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>'),UploadedFile::fake()->image('large.png')->size(2049),UploadedFile::fake()->image('wide.png',3001,10)] as $file){
            $this->put(route('stores.update',$store),$this->data(['logo_file'=>$file]))->assertSessionHasErrors('logo_file');
            $this->assertSame('https://shop.example/old.png',$store->fresh()->logo_url);
        }
        $this->assertSame([],Storage::disk('local')->allFiles('store-logos'));
    }
    public function test_upload_requires_admin_and_asset_route_rejects_missing_or_invalid_files():void {
        $this->post(route('stores.store'),$this->data(['logo_file'=>UploadedFile::fake()->image('logo.png')]))->assertRedirect('/login');
        $this->assertSame([],Storage::disk('local')->allFiles('store-logos'));
        $this->get('/logos/tiendas/'.str_repeat('a',32).'.png')->assertNotFound();$this->get('/logos/tiendas/.env')->assertNotFound();
    }
    public function test_failed_database_save_removes_only_the_new_upload():void {
        $this->actingAs(User::factory()->create());$this->withoutExceptionHandling();$conditions=\Mockery::mock(StoreConditions::class);$conditions->shouldReceive('configure')->once()->andThrow(new \RuntimeException('Save failed'));
        $this->app->instance(StoreConditions::class,$conditions);
        try {$this->post(route('stores.store'),$this->data(['logo_file'=>$this->png()]));$this->fail('Expected failure');}catch(\RuntimeException $e){$this->assertSame('Save failed',$e->getMessage());}
        $this->assertSame([],Storage::disk('local')->allFiles('store-logos'));
    }
}
