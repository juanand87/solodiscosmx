<?php
namespace App\Http\Controllers;
use App\Models\{User,Store,Offer,Album,ScrapeRun};
use App\Services\{StoreClient,ProductNormalizer,ScrapeDispatcher,StoreBranding};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Hash,RateLimiter};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class AdminController extends Controller {
    public function login(Request $r) {
        $empty=!User::exists();
        $setup=$empty && app()->isLocal() && in_array($r->ip(),['127.0.0.1','::1']);
        return view('auth',['setup'=>$setup,'needsSetup'=>$empty&&!$setup]);
    }
    public function authenticate(Request $r) {
        $data=$r->validate(['email'=>'required|email','password'=>'required|string']); $key='login:'.$r->ip();
        if (RateLimiter::tooManyAttempts($key,5)) throw ValidationException::withMessages(['email'=>'Demasiados intentos. Espera un minuto.']);
        RateLimiter::hit($key,60);
        if (!User::exists()) {
            abort_unless(app()->isLocal() && in_array($r->ip(),['127.0.0.1','::1']),403);
            $r->validate(['password'=>'required|min:12|confirmed','name'=>'required|max:100']);
            User::create(['name'=>$r->name,'email'=>$data['email'],'password'=>Hash::make($data['password'])]);
        }
        if (!Auth::attempt($data)) throw ValidationException::withMessages(['email'=>'Correo o contraseña incorrectos.']);
        RateLimiter::clear($key); $r->session()->regenerate(); return redirect()->route('admin');
    }
    public function logout(Request $r) { Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/'); }
    private function dashboardData(): array {
        $active=ScrapeRun::with('store')->whereIn('status',['queued','running'])->latest()->get();
        $recent=ScrapeRun::with('store')->whereNotIn('status',['queued','running'])->latest()->limit(15)->get();
        return ['stores'=>Store::withCount('offers')->latest()->get(),'runs'=>$active->concat($recent),'offerCount'=>Offer::count(),
            'pending'=>Offer::whereNull('excluded_reason')->where(fn($q)=>$q->whereNull('album_id')->orWhere('format','unknown'))->count()];
    }
    public function index() { return view('admin',$this->dashboardData()); }
    public function processQueue(\App\Services\QueueWorkerLauncher $launcher) {
        try {$state=$launcher->start();}
        catch(\RuntimeException $e){return redirect()->route('admin')->withErrors(['queue'=>$e->getMessage()]);}
        return redirect()->route('admin')->with('status',match($state){
            'empty'=>'No hay trabajos pendientes en la cola.',
            'running'=>'El trabajador ya está activo. Revisa el avance de las extracciones.',
            'starting'=>'Ya se está iniciando el trabajador. Revisa el avance en unos segundos.',
            default=>'Trabajador iniciado. Los trabajos pendientes se procesarán y verás su avance aquí.',
        });
    }
    public function progress() {
        $data=$this->dashboardData();
        return response()->json(['html'=>view('admin-live',$data)->render(),'active_runs'=>$data['runs']->whereIn('status',['queued','running'])->count()])->header('Cache-Control','no-store, private');
    }
    public function form(?Store $store=null) {
        $store??=new Store(['interval_hours'=>48,'active'=>true,'currency'=>'MXN','default_condition'=>'unknown']);
        return view('store-form',['store'=>$store,'partnerAccess'=>$store->exists?app(\App\Services\StorePartnerAccess::class)->status($store):null,'visibilityNotices'=>$store->exists?\App\Models\StoreVisibilityNotice::where('store_id',$store->id)->latest('id')->limit(10)->get():collect(),'signatures'=>$store->exists?\App\Models\PartnerAgreementSignature::where('store_id',$store->id)->latest('id')->get():collect()]);
    }
    public function save(Request $r,StoreClient $client,?Store $store=null) {
        $url=rtrim(trim((string)$r->input('url')),'/');
        if($r->input('platform')==='mixup'){
            try{$url=\App\Services\MixupCatalog::origin($url);}catch(\RuntimeException $e){throw ValidationException::withMessages(['url'=>$e->getMessage()]);}
            $r->merge(['currency'=>'MXN','default_condition'=>'new']);
        }
        if($r->input('platform')==='cdmania'&&in_array(strtolower(parse_url($url,PHP_URL_HOST)??''),['cdmania.cl','www.cdmania.cl'],true)&&in_array(parse_url($url,PHP_URL_PATH)??'',['','/'],true))$url=\App\Services\CdmaniaCatalog::URL;
        if($r->input('platform')==='prestashop'&&in_array(strtolower(parse_url($url,PHP_URL_HOST)??''),['elevenstore.cl','www.elevenstore.cl'],true))$url=\App\Services\PrestashopCatalog::URL;
        if($r->input('platform')==='jumpseller')$url=\App\Services\JumpsellerCatalog::origin($url);
        if($r->input('platform')==='woocommerce')$url=preg_replace('~/(?:tienda|shop)$~i','',$url);
        $r->merge(['url'=>$url]);
        $duplicateRule=function($attribute,$value,$fail)use($store){
            $duplicate=app(\App\Services\StoreDuplicates::class)->find($value,$store?->id);
            if($duplicate){
                $state=$duplicate->active?'activa':'pausada';
                $fail('Esta tienda ya está registrada como «'.$duplicate->name.'» ('.$duplicate->url.'), '.$state.'. Usa su registro existente para actualizar el catálogo.');
            }
        };
        $data=$r->validate([...app(\App\Services\StoreSocialLinks::class)->rules(),'name'=>'required|string|max:150','url'=>['bail','required','url:http,https','max:255',$duplicateRule],'platform'=>['required',Rule::in(['shopify','woocommerce','bsale','cdmania','prestashop','jumpseller','mixup'])],
            'currency'=>['required',Rule::in(in_array($r->input('platform'),['cdmania','prestashop'],true)?['MXN','USD','EUR','CLP']:['MXN','USD','EUR'])],'default_condition'=>['required',Rule::in(['unknown','new','used','category'])],
            'default_format'=>['sometimes','required',Rule::in(['unknown','cd','vinyl','category'])],
            'cd_format_categories'=>'nullable|string|max:5000','vinyl_format_categories'=>'nullable|string|max:5000',
            'category_format_fallback'=>['sometimes','required',Rule::in(['unknown','cd','vinyl'])],
            'new_condition_categories'=>'nullable|string|max:5000','used_condition_categories'=>'nullable|string|max:5000',
            'category_condition_fallback'=>['sometimes','required',Rule::in(['unknown','new','used'])],
            'interval_hours'=>'required|integer|min:6|max:168','active'=>'sometimes|boolean','logo_url'=>[Rule::excludeIf(fn()=>$r->hasFile('logo_file')),'nullable','url:http,https','max:2000'],'logo_file'=>'nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=3000,max_height=3000','commercial_agreement_active'=>'sometimes|boolean',
            'commercial_agreement_reference'=>[Rule::requiredIf($r->boolean('commercial_agreement_active')),'nullable','string','max:255'],
            'commercial_agreement_signed_at'=>[Rule::requiredIf($r->boolean('commercial_agreement_active')),'nullable','date_format:Y-m-d','before_or_equal:today'],
            'contact_email'=>'nullable|email:rfc|max:254','portal_limited'=>'sometimes|boolean','catalog_visibility_percent'=>'sometimes|required|integer|between:0,100'],
            ['url.unique'=>'Esta tienda ya está registrada. Usa el registro existente para actualizar su catálogo.',
             'commercial_agreement_reference.required'=>'Indica la referencia del documento firmado para activar el acuerdo comercial.',
             'commercial_agreement_reference.max'=>'La referencia del documento no puede superar los 255 caracteres.',
             'commercial_agreement_signed_at.required'=>'Indica la fecha de firma para activar el acuerdo comercial.',
             'commercial_agreement_signed_at.date_format'=>'Introduce una fecha de firma válida.',
             'commercial_agreement_signed_at.before_or_equal'=>'La fecha de firma no puede ser posterior a hoy.']);
        if($data['platform']==='prestashop'&&$data['url']!==\App\Services\PrestashopCatalog::URL)throw ValidationException::withMessages(['url'=>'El conector PrestaShop está adaptado para https://elevenstore.cl/elevenstore.']);
        if($data['platform']==='cdmania'&&$data['url']!==\App\Services\CdmaniaCatalog::URL)throw ValidationException::withMessages(['url'=>'El conector CDManía es específico para https://cdmania.cl.']);
        if(($data['default_format']??null)==='category'){
            $categories=app(\App\Services\CategoryConditions::class);
            $cd=$categories->rules($data['cd_format_categories']??null);
            $vinyl=$categories->rules($data['vinyl_format_categories']??null);
            if(!$cd&&!$vinyl)throw ValidationException::withMessages(['cd_format_categories'=>'Indica al menos una categoría de CDs o vinilos.']);
            if(array_intersect($cd,$vinyl))throw ValidationException::withMessages(['vinyl_format_categories'=>'Una misma categoría no puede indicar CD y vinilo a la vez.']);
        }
        if($data['default_condition']==='category'){
            $categories=app(\App\Services\CategoryConditions::class);
            $new=$categories->rules($data['new_condition_categories']??null);
            $used=$categories->rules($data['used_condition_categories']??null);
            if(!$new && !$used)throw ValidationException::withMessages(['new_condition_categories'=>'Indica al menos una categoría de nuevos o usados.']);
            if(array_intersect($new,$used))throw ValidationException::withMessages(['used_condition_categories'=>'Una misma categoría no puede indicar nuevo y usado a la vez.']);
        }
        try { $client->validateUrl($data['url']); } catch (\Throwable $e) { throw ValidationException::withMessages(['url'=>$e->getMessage()]); }
        if ($store?->exists && $store->offers()->exists() && ($store->url!==$data['url'] || $store->platform!==$data['platform'])) {
            throw ValidationException::withMessages(['url'=>'Para cambiar el dominio o la plataforma de una tienda con productos, pausa esta fuente y agrega una tienda nueva.']);
        }
        $data['url']=rtrim($data['url'],'/'); $data['active']=$r->boolean('active');
        if($r->has('portal_limited')){
            $data['portal_limited']=$r->boolean('portal_limited');
            if($data['portal_limited'])$r->validate(['catalog_visibility_percent'=>'required|integer|between:0,100']);
        }
        if($r->has('commercial_agreement_active')){
            $data['commercial_agreement_active']=$r->boolean('commercial_agreement_active');
            if($data['commercial_agreement_active']){
                if(!$store?->commercial_agreement_active || $store->commercial_agreement_reference!==$data['commercial_agreement_reference'] || $store->commercial_agreement_signed_at!==$data['commercial_agreement_signed_at']){
                    $data['commercial_agreement_version']=config('partner-plan.version');
                    $package=base_path('integrations/solodiscos-woocommerce.zip');$data['commercial_agreement_plugin_sha256']=is_file($package)?hash_file('sha256',$package):null;
                }
                $data['commercial_agreement_terminated_at']=null;$data['commercial_agreement_terminated_by']=null;
            }elseif($store?->commercial_agreement_active){
                $data['commercial_agreement_terminated_at']=now();$data['commercial_agreement_terminated_by']=null;
            }
            if($data['commercial_agreement_active'] && !$store?->commercial_agreement_active){
                $data['commercial_agreement_activated_at']=now();$data['commercial_agreement_activated_by']=$r->user('web')->id;
            }
        }
        unset($data['logo_file']);$upload=null;
        if($r->hasFile('logo_file')){
            $upload=app(\App\Services\StoreLogoUploads::class)->store($r->file('logo_file'));
            $data['logo_url']=$upload['url'];$data['logo_checked_at']=now();
        }
        try {$updated=app(\App\Services\StoreConditions::class)->configure($store??new Store,$data);}
        catch(\Throwable $e){if($upload&&!Store::where('logo_url',$upload['url'])->exists())\Illuminate\Support\Facades\Storage::disk('local')->delete($upload['path']);throw $e;}
        if(!empty($data['commercial_agreement_terminated_at']) && $store?->exists)\Illuminate\Support\Facades\DB::table('store_integrations')->where('store_id',$store->id)->update(['token_hash'=>null,'connected_token_hash'=>null,'updated_at'=>now()]);
        return redirect()->route('admin')->with('status',"Tienda guardada. Condición actualizada en $updated publicaciones; los rankings se recalcularán automáticamente.");
    }
    public function scrape(Store $store,ScrapeDispatcher $dispatcher) {
        $ok=$dispatcher->dispatch($store); return back()->with('status',$ok?'Extracción en cola. El trabajador la procesará.':'La tienda está pausada o ya tiene una extracción pendiente.');
    }
    public function refreshLogo(Store $store,StoreBranding $branding) {
        try { $logo=$branding->discover($store); return back()->with('status',$logo?'Logo actualizado desde el sitio de la tienda.':'No se encontró un logo. Puedes indicar su URL manualmente.'); }
        catch (\Throwable $e) { return back()->with('status','No se pudo consultar el logo: '.$e->getMessage()); }
    }
    public function offers(Request $r) {
        $query=Offer::with(['store','album']);
        if ($r->filled('q')) $query->where('title','like','%'.$r->string('q').'%');
        if ($r->boolean('pending')) $query->whereNull('excluded_reason')->where(fn($q)=>$q->whereNull('album_id')->orWhere('format','unknown'));
        return view('offers',['offers'=>$query->latest()->paginate(20)->withQueryString()]);
    }
    public function editOffer(Offer $offer) { return view('offer-form',compact('offer')); }
    public function saveOffer(Request $r,Offer $offer,ProductNormalizer $normalizer) {
        if ($offer->excluded_reason) throw ValidationException::withMessages(['format'=>'Este producto está excluido: '.$offer->excluded_reason.' No se publican libros ni accesorios.']);
        $data=$r->validate(['artist'=>'required|string|max:255','album'=>'required|string|max:255','format'=>['required',Rule::in(['cd','vinyl','unknown'])],'condition'=>['required',Rule::in(['new','used','unknown'])]]);
        $mode=$offer->store->default_condition;
        if(in_array($mode,['new','used']) && $data['condition']!==$mode)
            throw ValidationException::withMessages(['condition'=>'La condición está fijada por la configuración de la tienda. Cambia su modo a automático para editarla individualmente.']);
        $album=Album::firstOrCreate(['match_key'=>$normalizer->key($data['artist'],$data['album'])],['artist'=>$data['artist'],'title'=>$data['album']]);
        $offer->update(['album_id'=>$album->id,'format'=>$data['format'],'condition'=>$data['condition'],'reviewed'=>true]);
        \App\Services\PriceHistory::invalidate();
        return redirect()->route('offers')->with('status','Clasificación guardada y protegida de futuras importaciones.');
    }
}
