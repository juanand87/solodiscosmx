<?php
namespace App\Services;
use App\Models\{Store,Offer,Album,ScrapeRun};
use Illuminate\Support\Facades\DB;
use RuntimeException;
class CatalogImporter {
    private array $discogsNewIds=[];
    private int $invalidPrices=0;
    private array $knownExternalIds=[];
    private int $ignoredUnavailable=0;
    private int $pendingIdentities=0;
    public function __construct(private StoreClient $client, private ProductNormalizer $normalizer, private BillboardIdentityResolver $billboard,private PuntoMusicalReview $punto,private AlToqueReview $altoque,private NeedleIdentityResolver $needle) {}
    public function run(ScrapeRun $run): void {
        $this->discogsNewIds=[];
        $state=$run->continuation_state??[];
        $this->invalidPrices=(int)($state['invalid_prices']??0);
        $this->pendingIdentities=(int)($state['pending_identities']??0);
        $store=$run->store;
        $this->knownExternalIds=array_fill_keys($store->offers()->pluck('external_id')->all(),true);$this->ignoredUnavailable=(int)($state['ignored_unavailable']??0);
        if (!$store->active) { $run->update(['status'=>'cancelled','message'=>'Tienda pausada.','finished_at'=>now()]); return; }
        $pagedConnector=match($store->platform){
            'prestashop'=>PrestashopCatalog::class,
            'jumpseller'=>JumpsellerCatalog::class,
            'mixup'=>MixupCatalog::class,
            default=>null,
        };
        $stateKey=$store->platform.'_';
        $isMusiclab=$store->platform==='shopify' && MusiclabCatalog::handles($store->url);
        $isEmma=$store->platform==='shopify' && EmmaCatalog::handles($store->url);
        $isSelecto=$store->platform==='shopify' && SelectoBeatsCatalog::handles($store->url);
        $isSalvaje=$store->platform==='shopify' && SalvajeCatalog::handles($store->url);
        $pacedShopifyName=$isSalvaje?'Salvaje':($isSelecto?'Selecto Beats':($isEmma?'Emma':'Musiclab'));
        if(($isMusiclab||$isEmma||$isSelecto||$isSalvaje) && !$run->started_at && !$state)$store->update(['next_page'=>1,'cycle_started_at'=>null]);
        if($store->platform==='mixup' && ($state['mixup_policy_version']??null)!==MixupCatalog::POLICY_VERSION){
            $state=['mixup_policy_version'=>MixupCatalog::POLICY_VERSION];
            $this->invalidPrices=0;$this->pendingIdentities=0;$this->ignoredUnavailable=0;
            $store->update(['next_page'=>1,'cycle_started_at'=>null]);
            $run->update(['continuation_state'=>$state]);
        }
        if($pagedConnector&&!$run->started_at&&!$state)$store->update(['next_page'=>1,'cycle_started_at'=>null]);
        $run->update(['status'=>'running','started_at'=>$run->started_at??now(),'heartbeat_at'=>now()]); $store->update(['last_attempt_at'=>now()]);
        $previousImported=(int)$run->imported;$seen=[]; $skipped=(int)($state['skipped']??0);$invalidBsale=0; $started=$store->cycle_started_at??now()->startOfSecond();
        $store->update(['cycle_started_at'=>$started]);
        if (!$store->logo_url && !$store->logo_checked_at) {
            try { app(StoreBranding::class)->discover($store); } catch (\Throwable) { /* Branding never prevents a catalogue update. */ }
        }
        try {
            $shopifyCollections=$store->platform==='shopify'?(config('scraping.shopify_collections',[])[parse_url($store->url,PHP_URL_HOST)]??[]):[];
            $shopifyHost=preg_replace('/^www\./i','',parse_url($store->url,PHP_URL_HOST)??'');
            $shopifyUntilEmpty=$isMusiclab || $isSalvaje || $store->platform==='shopify' && (config('scraping.shopify_catalogs',[])[$shopifyHost]['until_empty']??false);
            $shopifyIds=[];
            $reported=0;$cdmaniaTotal=null;$cdmaniaIds=[];$batchStarted=microtime(true);
            $wooSettings=$store->platform==='woocommerce'?(config('scraping.woocommerce_catalogs',[])[parse_url($store->url,PHP_URL_HOST)]??[]):[];
            $pageSize=$isSelecto?SelectoBeatsCatalog::PAGE_SIZE:match($store->platform){'mixup'=>100,'prestashop'=>60,'jumpseller'=>30,default=>max(1,min(100,(int)($wooSettings['page_size']??100)))};
            $maxPages=$store->platform==='mixup'?10000:(int)ceil(20000/$pageSize);$firstPage=(int)($store->next_page??1);
            for ($page=$firstPage;$page<=$maxPages;$page++) {
                $run->update(['current_page'=>$page,'heartbeat_at'=>now()]);
                $batch=null;
                if($pagedConnector){
                    $collection=(int)($state[$stateKey.'collection']??0);
                    $sourcePage=(int)($state[$stateKey.'page']??1);
                    $connector=app($pagedConnector);
                    try {
                        $batch=$connector instanceof MixupCatalog
                            ? $connector->page($store->url,$collection,$sourcePage,$state['mixup_cursor']??null)
                            : ($connector instanceof PrestashopCatalog
                            ? $connector->page($store->url,$collection,$sourcePage,$this->knownExternalIds)
                            : $connector->page($store->url,$collection,$sourcePage));
                        if($connector instanceof MixupCatalog){
                            $state['mixup_cursor']=$batch['cursor'];
                            $state['mixup_outside_price_range'][$collection]=$batch['outside_price_range']??0;
                        }
                    } catch (MixupTemporaryException $error) {
                        $attempt=(int)($state['mixup_retries']??0)+1;
                        if($attempt>3)throw new RuntimeException($error->getMessage().' Se agotaron 3 reintentos. Usa Extraer para retomar el avance guardado.',0,$error);
                        $state['mixup_retries']=$attempt;
                        $run->update(['status'=>'queued','continuation_state'=>$state,'heartbeat_at'=>now(),
                            'message'=>$error->getMessage().' Lote '.$page.' guardado para reintento '.$attempt.' de 3.']);
                        return;
                    } catch (\Illuminate\Http\Client\ConnectionException|\GuzzleHttp\Exception\ConnectException $error) {
                        $attempt = ($state['connection_retries'] ?? 0) + 1;
                        if ($store->platform !== 'jumpseller' || $attempt > 3) throw $error;
                        $state['connection_retries'] = $attempt;
                        $run->update(['status'=>'queued','continuation_state'=>$state,
                            'message'=>"Conexión interrumpida. Página $page guardada para reintento $attempt de 3."]);
                        return;
                    }
                    unset($state['connection_retries']);
                    unset($state['mixup_retries']);
                    $products=$batch['products'];
                    $categorySize=$batch['total']??$batch['page_count'];
                    if(isset($state[$stateKey.'total'])&&(int)$state[$stateKey.'total']!==$categorySize){
                        throw new RuntimeException('El total de la categoría cambió durante la extracción. Se conservan las publicaciones ausentes.');
                    }
                    $state[$stateKey.'total']=$categorySize;
                    $sharedProducts=[];
                    // At the start of CDs, all IDs in a legacy checkpoint came from vinyl.
                    if($store->platform==='jumpseller' && $collection===1 && $sourcePage===1){
                        foreach($state[$stateKey.'ids']??[] as $id=>$origin){
                            if($origin===true)$state[$stateKey.'ids'][$id]=0;
                        }
                    }
                    $repeatedOnPage=0;
                    foreach($products as $product){
                        if(isset($state[$stateKey.'ids'][$product['id']])){
                            $previous=$state[$stateKey.'ids'][$product['id']];
                            if($store->platform==='jumpseller' && $collection===1 && $previous===0){
                                $sharedProducts[$product['id']]=true;
                                $state[$stateKey.'ids'][$product['id']]=$collection;
                                continue;
                            }
                            if($store->platform==='jumpseller' && JumpsellerCatalog::origin($store->url)==='https://www.vinilosbrieba.cl'){
                                $sharedProducts[$product['id']]=true;
                                $repeatedOnPage++;
                                continue;
                            }
                            throw new RuntimeException($store->name.' repitió productos entre páginas o categorías; se conserva el catálogo para revisión.');
                        }
                        $state[$stateKey.'ids'][$product['id']]=$store->platform==='jumpseller'?$collection:true;
                    }
                    if($repeatedOnPage){
                        if($repeatedOnPage===count($products)){
                            throw new RuntimeException("La página $sourcePage de la categoría repitió todos sus productos. Se conserva el avance para revisión.");
                        }
                        $state['pagination_overlaps']=($state['pagination_overlaps']??0)+$repeatedOnPage;
                    }
                    $pageCount=$batch['page_count']??max(1,(int)ceil($batch['total']/$pageSize));
                    $run->update(['message'=>$store->name.' · '.$batch['category'].' · '.($store->platform==='mixup'?'lote '.$sourcePage.' · '.$batch['total'].' productos de origen':'página '.$sourcePage.' de '.$pageCount).'.']);
                } elseif ($store->platform==='cdmania') {
                    $batch=app(CdmaniaCatalog::class)->page($store->url,$page);$products=$batch['products'];
                    if($cdmaniaTotal!==null&&$cdmaniaTotal!==$batch['total'])throw new RuntimeException('El total de CDManía cambió durante el recorrido; se conservan las publicaciones ausentes.');
                    $cdmaniaTotal=$batch['total'];
                    $run->update(['message'=>'CDManía · página '.$page.' de '.max(1,(int)ceil($cdmaniaTotal/100)).' · '.$cdmaniaTotal.' productos de origen.']);
                } elseif ($store->platform==='bsale') {
                    $run->update(['message'=>'Colección '.app(BsaleCatalog::class)->collections($store->url)[$store->bsale_collection??0].' · consultando página '.$page.'.']);
                    $batch=app(BsaleCatalog::class)->page($store->url,(int)($store->bsale_collection??0),$page);$products=$batch['products'];$invalidBsale+=$batch['skipped'];
                } elseif($isMusiclab||$isEmma||$isSelecto||$isSalvaje){
                    $musiclab=app($isSalvaje?SalvajeCatalog::class:($isSelecto?SelectoBeatsCatalog::class:($isEmma?EmmaCatalog::class:MusiclabCatalog::class)))->page($store->url,$page,$state);
                    $state=$musiclab['state'];$products=$musiclab['products'];
                    unset($state['musiclab_retries'],$state['musiclab_retry_after']);
                    if($musiclab['preparing']){
                        $state['musiclab_retry_after']=5;
                        $run->update(['status'=>'queued','continuation_state'=>$state,'message'=>$musiclab['message'],'heartbeat_at'=>now()]);
                        return;
                    }
                } else {
                    $path=$store->platform==='shopify'?'/products.json':'/wp-json/wc/store/v1/products';
                    if ($store->platform==='woocommerce') $path=config('scraping.woocommerce_endpoints',[])[parse_url($store->url,PHP_URL_HOST)]??$path;
                    if ($shopifyCollections) {
                        $slug=$shopifyCollections[$store->shopify_collection??0]??throw new RuntimeException('Colección Shopify no reconocida.');
                        $path='/collections/'.$slug.'/products.json';
                        $run->update(['message'=>'Colección '.$slug.' · consultando página '.$page.'.']);
                    }
                    $query=$store->platform==='shopify'?['limit'=>100,'page'=>$page]:['per_page'=>$pageSize,'page'=>$page,'stock_status'=>['instock','outofstock','onbackorder']];
                    if($store->platform==='woocommerce'&&($wooSettings['send_per_page']??true)===false)unset($query['per_page']);
                    $data=$this->client->get($store->url,$path,$query);
                    $products=$store->platform==='shopify'?($data['products']??null):$data;
                }
                if (!is_array($products) || !array_is_list($products)) throw new RuntimeException('Formato de catálogo inesperado.');
                if (!$products && !$pagedConnector && $store->platform!=='bsale' && !$shopifyCollections) break;
                if($shopifyUntilEmpty){
                    foreach($products as $product){
                        $id=(string)($product['id']??'');
                        if($id==='')throw new RuntimeException('Producto Shopify sin identificador. Se conservan las publicaciones ausentes.');
                        $key=($shopifyCollections?$slug:'catalogue').':'.$id;
                        if(isset($shopifyIds[$key]))throw new RuntimeException('Shopify repitió productos entre páginas. Recorrido detenido; se conservan las publicaciones ausentes.');
                        $shopifyIds[$key]=true;
                    }
                }
                foreach ($products as $product) {
                    if ($store->platform==='shopify') {
                        foreach ($product['variants']??[] as $variant) {
                            $id=(string)($variant['id']??'');
                            if (!$id) throw new RuntimeException('Variante sin identificador.');
                            $variantStock=array_key_exists('available',$variant)?($variant['available']?'in_stock':'out_of_stock'):'unknown';
                            if(!$this->shouldImport($id,$variantStock))continue;
                            $title=($product['title']??'').' '.(($variant['title']??'')==='Default Title'?'':($variant['title']??''));
                            $metadata=($product['product_type']??'').' '.(is_array($product['tags']??null)?implode(' ',$product['tags']):($product['tags']??''));
                            $seen[]=$this->save($store,$id,trim($title),$metadata,$product['body_html']??'',rtrim($store->url,'/').'/products/'.($product['handle']??'').'?variant='.$id,
                                $product['images'][0]['src']??null,$variant['price']??null,array_key_exists('available',$variant)?($variant['available']?'in_stock':'out_of_stock'):'unknown',$store->currency,
                            ['product_title'=>$product['title']??'','salvaje_collections'=>$product['_salvaje_collections']??[],'selecto_collections'=>$product['_selecto_collections']??[],'selecto_detail'=>$product['_selecto_detail']??[],'selecto_gift_card'=>$product['_selecto_gift_card']??false,'emma_collections'=>$product['_emma_collections']??[],'musiclab_exclusion_collection'=>$product['_musiclab_exclusion']??null,'product_type'=>$product['product_type']??'','vendor'=>$product['vendor']??'','collection'=>$shopifyCollections?$slug:null,'reported_stock_quantity'=>(!array_key_exists('inventory_management',$variant) || $variant['inventory_management'])?($variant['inventory_quantity']??null):null,'tags'=>is_array($product['tags']??null)?$product['tags']:explode(',',$product['tags']??''),'sku'=>$variant['sku']??null,'barcode'=>$variant['barcode']??null,'variant_title'=>($variant['title']??'')==='Default Title'?'':($variant['title']??'')]);
                        }
                    } elseif (in_array($store->platform,['bsale','cdmania','prestashop','jumpseller','mixup'],true)) {
                        if(isset($sharedProducts[$product['id']]))continue;
                        if($store->platform==='cdmania'){
                            if(isset($cdmaniaIds[$product['id']]))throw new RuntimeException('CDManía repitió una página del catálogo; recorrido detenido.');
                            $cdmaniaIds[$product['id']]=true;
                        }
                        if($store->platform==='mixup' && !empty($product['source']['catalog_exclusion']) && !isset($this->knownExternalIds[(string)$product['id']]))continue;
                        if(!$this->shouldImport((string)$product['id'],$product['availability']))continue;
                        if($store->platform==='mixup' && ($product['source']['identity_pending']??false) && !Offer::where('store_id',$store->id)->where('external_id',$product['id'])->where('reviewed',true)->exists())$this->pendingIdentities++;
                        $seen[]=$this->save($store,$product['id'],$product['title'],$product['metadata'],$product['description'],$product['url'],$product['image'],$product['price'],$product['availability'],$product['currency']??$store->currency,$product['source']);
                    } else {
                        if (($product['type']??'')==='variable') { $skipped++; continue; }
                        $prices=$product['prices']??[]; $raw=$prices['price']??null;
                        $price=is_numeric($raw)?((float)$raw / (10**(int)($prices['currency_minor_unit']??2))):null;
                        $metadata=implode(' ',array_column($product['categories']??[],'name')).' '.strip_tags($product['short_description']??'');
                        $attributeHints=[];
                        foreach ($product['attributes']??[] as $attribute) {
                            $hint=($attribute['name']??'').': '.implode(' ',array_column($attribute['terms']??[],'name'));
                            $metadata.=' '.$hint; $attributeHints[]=$hint;
                        }
                        $stock=array_key_exists('is_in_stock',$product)?($product['is_in_stock']?'in_stock':'out_of_stock'):'unknown';
                        if ($product['is_on_backorder']??false) $stock='backorder';
                        $purchaseText=($product['stock_availability']['text']??'').' '.($product['add_to_cart']['text']??'').' '.($product['add_to_cart']['single_text']??'');
                        if (preg_match('/avisarme|av[ií]same|notificar|notify me|agotad[oa]|sin (?:stock|existencias)|out of stock/iu',$purchaseText)) $stock='out_of_stock';
                        elseif (array_key_exists('is_purchasable',$product) && !$product['is_purchasable'] && $stock==='in_stock') $stock='unknown';
                        if(!$this->shouldImport((string)$product['id'],$stock))continue;
                        $seen[]=$this->save($store,(string)$product['id'],$product['name']??'',$metadata,($product['short_description']??'')."\n".($product['description']??''),$product['permalink']??$store->url,$product['images'][0]['src']??null,$price,$stock,$prices['currency_code']??$store->currency,
                            ['categories'=>array_column($product['categories']??[],'name'),'category_slugs'=>array_column($product['categories']??[],'slug'),'tags'=>array_column($product['tags']??[],'name'),'attributes'=>$attributeHints,'sku'=>$product['sku']??null,'barcode'=>$product['global_unique_id']??null,'reported_price'=>$raw,'reported_stock_quantity'=>app(StockQuantities::class)->wooReported($product)]);
                    }
                    if (count($seen)>=$reported+10) { $reported=count($seen); $run->update(['imported'=>$previousImported+$reported,'heartbeat_at'=>now()]); }
                }
                if($this->discogsNewIds){$ids=$this->discogsNewIds;$this->discogsNewIds=[];app(DiscogsArtistRuns::class)->enqueue($ids);}
                $run->update(['imported'=>$previousImported+count($seen),'heartbeat_at'=>now()]);
                if($pagedConnector){
                    if(!$batch['has_next']&&$collection+1>=count($pagedConnector::COLLECTIONS))break;
                    if($batch['has_next']){
                        $state[$stateKey.'page']=$sourcePage+1;
                    }else{
                        $state[$stateKey.'collection']=$collection+1;
                        $state[$stateKey.'page']=1;
                        unset($state[$stateKey.'total']);
                        if($store->platform==='mixup')unset($state['mixup_cursor']);
                    }
                    if($page===$maxPages)throw new RuntimeException('Límite de páginas alcanzado. Se conservan las publicaciones ausentes.');
                    $store->update(['next_page'=>$page+1]);
                    $run->update(['continuation_state'=>array_replace($state,['skipped'=>$skipped,'invalid_prices'=>$this->invalidPrices,'ignored_unavailable'=>$this->ignoredUnavailable,'pending_identities'=>$this->pendingIdentities]),
                        'status'=>'queued','message'=>$store->name.' · '.$batch['category'].' página '.$sourcePage.' procesada. El siguiente lote continuará automáticamente.']);return;
                }
                if($store->platform==='cdmania'&&!$batch['has_next'])break;
                if ($shopifyCollections && ($shopifyUntilEmpty?!$products:count($products)<100)) {
                    if ((int)$store->shopify_collection+1<count($shopifyCollections)) {
                        $store->update(['shopify_collection'=>(int)$store->shopify_collection+1,'next_page'=>1]);$page=0;sleep(2);continue;
                    }
                    break;
                }
                if ($store->platform==='bsale' && !$batch['has_next']) {
                    if ((int)$store->bsale_collection+1<count(app(BsaleCatalog::class)->collections($store->url))) {
                        $store->update(['bsale_collection'=>(int)$store->bsale_collection+1,'next_page'=>1]);$page=0;sleep(2);continue;
                    }
                    break;
                }
                if ($store->platform!=='bsale' && !$shopifyUntilEmpty && count($products)<$pageSize) break;
                if ($page===$maxPages) throw new RuntimeException('Límite de 20.000 publicaciones alcanzado; catálogo incompleto.');
                $store->update(['next_page'=>$page+1]);
                if($isMusiclab||$isEmma||$isSelecto||$isSalvaje){
                    $state=array_replace($state,['skipped'=>$skipped,'invalid_prices'=>$this->invalidPrices,'ignored_unavailable'=>$this->ignoredUnavailable,'pending_identities'=>$this->pendingIdentities,'musiclab_retry_after'=>5]);
                    $run->update(['status'=>'queued','continuation_state'=>$state,'message'=>$pacedShopifyName.': página '.$page.' procesada. La siguiente continuará después de una pausa.','heartbeat_at'=>now()]);
                    return;
                }
                if($store->platform==='woocommerce'&&!empty($wooSettings['pages_per_batch'])&&($page-$firstPage+1>=(int)$wooSettings['pages_per_batch']
                    || (!empty($wooSettings['batch_seconds'])&&microtime(true)-$batchStarted>=(int)$wooSettings['batch_seconds']))){
                    $run->update(['continuation_state'=>['skipped'=>$skipped,'invalid_prices'=>$this->invalidPrices,'ignored_unavailable'=>$this->ignoredUnavailable,'pending_identities'=>$this->pendingIdentities],'status'=>'queued','message'=>'Avance guardado hasta la página '.$page.'. El siguiente lote continuará automáticamente.','heartbeat_at'=>now()]);
                    return;
                }
                $pauseMs=(int)($wooSettings['page_pause_ms']??2000);
                usleep($pauseMs * 1000);
            }
            // Page overlap can displace unseen products. Only reconcile absences on a clean pass.
            if(!empty($state['pagination_overlaps'])){
                DB::transaction(function()use($store,$run,$state,$previousImported,$seen){
                    $run->update(['status'=>'warning','finished_at'=>now(),'imported'=>$previousImported+count($seen),
                        'message'=>'Recorrido terminado con '.$state['pagination_overlaps'].' apariciones repetidas entre páginas. Se conservaron las ofertas ausentes sin estimar ventas por ausencia.']);
                    $store->update(['next_page'=>1,'cycle_started_at'=>null]);
                });
                PriceHistory::invalidate();
                return;
            }
            $previous=$store->offers()->when($store->platform==='mixup',fn($q)=>$q->whereNull('excluded_reason'))->count();
            $total=$store->offers()->where('checked_at','>=',$started)->count();
            if ($previous>10 && $total<$previous*0.6) throw new RuntimeException('Caída anormal del catálogo: se conservaron las ofertas ausentes para revisión.');
            $store->offers()->where('checked_at','<',$started)->whereNull('missing_since')->update(['missing_since'=>$started,'seo_updated_at'=>now()]);
            $run->update(['message'=>'Verificando el stock de publicaciones ausentes.','heartbeat_at'=>now()]);
            $missingStock=app(MissingStockReview::class)->review($store,20,fn($checked)=>$run->update(['heartbeat_at'=>now(),'message'=>'Verificando el stock de publicaciones ausentes: '.$checked.' revisadas.']));
            PriceHistory::invalidate();
            $message='Catálogo actualizado. Las ofertas sin stock o ausentes del recorrido completo se conservan despublicadas.';
            if($missingStock['changed'])$message.=' Se confirmó un cambio de stock en '.$missingStock['changed'].' publicaciones ausentes.';
            if ($skipped) $message.=" Se omitieron $skipped productos variables de WooCommerce: requieren conector de variantes.";
            if ($invalidBsale) $message.=" Se omitieron $invalidBsale registros Bsale sin identificador, título o enlace válido.";
            if ($this->invalidPrices) $message.=" Se dejaron {$this->invalidPrices} publicaciones sin precio válido y despublicadas para revisión.";
            if ($this->ignoredUnavailable) $message.=' Se omitieron '.$this->ignoredUnavailable.' productos sin stock confirmado que nunca se habían registrado en SoloDiscos.';
            if ($this->pendingIdentities) $message.=' Quedaron '.$this->pendingIdentities.' productos sin artista verificable; no se publican hasta identificarlo.';
            if($store->platform==='mixup' && ($outside=array_sum($state['mixup_outside_price_range']??[])))$message.=' Mixup informó '.$outside.' registros fuera del catálogo con precio consultable; no se importaron.';
            DB::transaction(function()use($store,$run,$started,$skipped,$invalidBsale,$seen,$message,$previousImported){
                if(!$skipped && !$invalidBsale && $store->platform!=='mixup')app(StockQuantities::class)->missingSales($store,$started);
                $run->update(['status'=>($skipped || $invalidBsale || $this->invalidPrices || $this->pendingIdentities)?'warning':'success','imported'=>$previousImported+count($seen),'message'=>$message,'finished_at'=>now()]);
                $store->update(['last_success_at'=>now(),'next_page'=>1,'cycle_started_at'=>null,'bsale_collection'=>0,'shopify_collection'=>0]);
            });
        } catch (MusiclabRateLimit $e) {
            $attempt=(int)($state['musiclab_retries']??0)+1;
            $state['musiclab_retries']=$attempt;
            $state['musiclab_retry_after']=max($e->retryAfter,[1=>60,2=>180,3=>600][$attempt]??600);
            $state=array_replace($state,['skipped'=>$skipped,'invalid_prices'=>$this->invalidPrices,'ignored_unavailable'=>$this->ignoredUnavailable,'pending_identities'=>$this->pendingIdentities]);
            $run->update(['status'=>$attempt<=3?'queued':'failed','continuation_state'=>$state,'heartbeat_at'=>now(),'finished_at'=>$attempt<=3?null:now(),
                'message'=>$attempt<=3?$pacedShopifyName.' respondió HTTP 429. Página '.$page.' guardada; reintento '.$attempt.' de 3 después de '.$state['musiclab_retry_after'].' segundos.':$pacedShopifyName.' respondió HTTP 429. Se agotaron 3 reintentos; el avance se conserva. Usa Extraer para retomar.']);
        } catch (\Throwable $e) {
            if($this->discogsNewIds){$ids=$this->discogsNewIds;$this->discogsNewIds=[];try{app(DiscogsArtistRuns::class)->enqueue($ids);}catch(\Throwable $queueError){report($queueError);}}
            $message=$e->getMessage();
            if($isMusiclab && preg_match('/\bHTTP(?: request returned status code)?\s*:?[ ]*401\b/',$message))$message='Musiclab rechazó la consulta del catálogo (HTTP 401). Se conservan el avance y las publicaciones existentes. Usa Extraer ahora para reintentar el lote guardado; si persiste, el acceso debe restablecerse antes de continuar.';
            if(NinetyNineRecords::handles($store->url) && preg_match('/\b403\b/',$message))$message='99 Records bloqueó el acceso automático (HTTP 403). Se requiere habilitar el acceso del servidor o acordar un feed de catálogo con la tienda. Se conservan las publicaciones existentes.';
            $run->update(['status'=>'failed','imported'=>$previousImported+count($seen),'message'=>mb_substr($message,0,2000),'finished_at'=>now()]);
        }
    }
    private function save(Store $store,string $external,string $title,string $metadata,string $description,string $url,?string $image,mixed $price,string $stock,string $currency,array $source=[]): int {
        // All price/history columns are DECIMAL(14,2). Bad source values must never abort the whole catalogue.
        $validPrice=is_numeric($price) && is_finite((float)$price) && (float)$price>=0 && round((float)$price,2)<=999999999999.99;
        if(!$validPrice && $price!==null && $price!==''){
            $this->invalidPrices++;
            $source['price_issue']=['reported'=>is_scalar($source['reported_price']??$price)?mb_substr((string)($source['reported_price']??$price),0,200):get_debug_type($price),
                'reason'=>'Precio inválido o fuera del rango admitido. Se conserva sin precio y no se publica.'];
        }
        $price=$validPrice?round((float)$price,2):null;
        $title=html_entity_decode($title,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $source['identifiers']=app(ProductIdentifiers::class)->extract($source,$description);
        if($store->platform==='shopify' && SalvajeCatalog::handles($store->url)){
            $source=app(SalvajeCatalog::class)->enrich($title,$source,$description);
            if(($source['identity_pending']??false) && empty($source['catalog_exclusion']) && !Offer::where('store_id',$store->id)->where('external_id',$external)->where('reviewed',true)->exists())$this->pendingIdentities++;
        }
        if($store->platform==='shopify' && SelectoBeatsCatalog::handles($store->url)){
            $source=app(SelectoBeatsCatalog::class)->enrich($title,$source,$description);
            if(($source['identity_pending']??false) && empty($source['catalog_exclusion']) && !Offer::where('store_id',$store->id)->where('external_id',$external)->where('reviewed',true)->exists())$this->pendingIdentities++;
        }
        if($store->platform==='shopify' && EmmaCatalog::handles($store->url)){
            $source=app(EmmaCatalog::class)->enrich($title,$source,$description);
            if(($source['identity_pending']??false) && empty($source['catalog_exclusion']) && !Offer::where('store_id',$store->id)->where('external_id',$external)->where('reviewed',true)->exists())$this->pendingIdentities++;
        }
        if($store->platform==='shopify' && MusiclabCatalog::handles($store->url)){
            $source=app(MusiclabCatalog::class)->enrich($title,$source);
            if(($source['identity_pending']??false) && empty($source['catalog_exclusion']) && !Offer::where('store_id',$store->id)->where('external_id',$external)->where('reviewed',true)->exists())$this->pendingIdentities++;
        }
        if($store->platform==='shopify' && RevanchaIdentity::handles($store->url)) {
            $source=app(RevanchaIdentity::class)->enrich($title,$source);
            if($source['identity_pending'] && !Offer::where('store_id',$store->id)->where('external_id',$external)->where('reviewed',true)->exists())$this->pendingIdentities++;
        }
        if($store->platform==='woocommerce' && NinetyNineRecords::handles($store->url)) {
            if(strtoupper($currency)!=='MXN')throw new RuntimeException('99 Records informó una moneda distinta de MXN. Se conserva la moneda de origen y se detiene la importación para revisión.');
            if(!Offer::where('store_id',$store->id)->where('external_id',$external)->where('reviewed',true)->exists()){
                $source=app(NinetyNineRecords::class)->enrich($title,$source,$description,$url);
                if($source['identity_pending']??false)$this->pendingIdentities++;
            }
        }
        $isNeedle=in_array(parse_url($store->url,PHP_URL_HOST),['needle.cl','www.needle.cl']);
        if($isNeedle)$source=$this->needle->enrich($title,$source,$description);
        if (parse_url($store->url,PHP_URL_HOST)==='puntomusical.cl') $source=$this->punto->enrich($title,$source,$description);
        if (parse_url($store->url,PHP_URL_HOST)==='altoquerecords.cl') $source=$this->altoque->enrich($title,$source,$description);
        if (parse_url($store->url,PHP_URL_HOST)==='www.billboard.cl') {
            unset($source['artist'],$source['album']);
            $previous=Offer::where('store_id',$store->id)->where('external_id',$external)->first()?->source_metadata??[];
            $verified=$previous['verified_identity']??null;
            $identity=$this->billboard->resolve($title,$verified);
            if ($verified && ($verified['title_hash']??'')===hash('sha256',$title)) {
                $source['verified_identity']=$verified;
                $source['barcode']=$previous['barcode']??null;
                $source['identifiers']=app(ProductIdentifiers::class)->extract($source,$description);
            }
            $source['identity_pending']=$identity===null;
            $source['identity_evidence']=$identity['evidence']??'Sin separación inequívoca de artista y álbum';
            if ($identity) { $source['artist']=$identity['artist'];$source['album']=$identity['album']; }
        }
        if (!$title || !$external) throw new RuntimeException('Producto sin título o identificador.');
        $preorder=(bool)preg_match('/\b(preventa|pre[ -]?order)\b/iu',$title.' '.$metadata);
        if(array_key_exists('emma_preorder',$source)||array_key_exists('selecto_preorder',$source)||array_key_exists('salvaje_preorder',$source)){
            if($stock==='in_stock' && ($preorder||($source['emma_preorder']??false)||($source['selecto_preorder']??false)||($source['salvaje_preorder']??false)))$stock='preorder';
        }elseif($preorder)$stock='preorder';
        return DB::transaction(function() use($store,$external,$title,$description,$url,$image,$price,$stock,$currency,$metadata,$source,$isNeedle) {
            $conditionStore=Store::whereKey($store->id)->lockForUpdate()->firstOrFail();
            $conditionMode=$conditionStore->default_condition;
            $parsed=app(StoreFormats::class)->parse($conditionStore,$title,$metadata,$source,$description);
            // Serialize catalogue refreshes with automatic identity association so a
            // scrape cannot overwrite an identification committed during its save.
            $offer=Offer::where(['store_id'=>$store->id,'external_id'=>$external])->lockForUpdate()->first()
                ?? new Offer(['store_id'=>$store->id,'external_id'=>$external]);
            $isNew=!$offer->exists;
            $previous=$offer->exists?app(StockQuantities::class)->previous($offer):null;
            $quantity=app(StockQuantities::class)->reading($stock,$source);
            $plain=app(ProductDescription::class)->fromHtml($description);
            $values=['title'=>$title,'description'=>$plain,'url'=>$this->safeUrl($url)??$store->url,'image'=>$this->safeUrl($image),
                'price'=>is_numeric($price)&&$price>=0?$price:null,'currency'=>strtoupper($currency),'availability'=>$stock,'checked_at'=>now(),'missing_since'=>null,
                'source_metadata'=>$source,'excluded_reason'=>$parsed['excluded_reason'],'format_evidence'=>$parsed['format_evidence']];
            if (!$offer->reviewed) {
                $values['format']=$parsed['format']; $values['condition']=$parsed['condition'];
                $values['album_id']=$isNeedle?$this->needle->albumId($parsed,$source):($parsed['artist'] && !$parsed['excluded_reason']?Album::firstOrCreate(['match_key'=>$this->normalizer->key($parsed['artist'],$parsed['album'])],['artist'=>mb_substr($parsed['artist'],0,255),'title'=>mb_substr($parsed['album'],0,255)])->id:null);
            }
            if ($parsed['excluded_reason'] && !($conditionStore->platform==='mixup' && $offer->reviewed)) $values['format']='unknown';
            if(array_key_exists('selecto_condition',$source)){
                if(!$offer->reviewed)$values['condition']=$source['selecto_condition'];
            }elseif(array_key_exists('emma_condition',$source)){
                if(!$offer->reviewed)$values['condition']=$source['emma_condition'];
            }elseif(in_array($conditionMode,['new','used']))$values['condition']=$conditionMode;
            elseif($conditionMode==='category' && !$offer->reviewed)$values['condition']=app(CategoryConditions::class)->identify($conditionStore,$source);
            if($conditionStore->platform==='mixup' && !$offer->reviewed)$values['condition']='new';
            $values+=$quantity+['stock_quantity_checked_at'=>now()];
            app(CatalogIdentity::class)->preserveOnImport($offer,$values);
            $offer->fill($values); $changed=$offer->isDirty(['price','availability','currency','stock_quantity','stock_quantity_source']); $offer->save();
            $observation=['offer_id'=>$offer->id,'price'=>$offer->price,'availability'=>$stock,'currency'=>$offer->currency,
                'created_at'=>now(),'previous_checked_at'=>$previous['created_at']??null]+$quantity;
            $observationId=$changed?DB::table('offer_observations')->insertGetId($observation):null;
            app(OfferEvents::class)->record($offer,$previous,$observation,$observationId,!$store->last_success_at);
            app(PriceHistory::class)->record($offer);
            if($isNew)$this->discogsNewIds[]=$offer->id;
            return $offer->id;
        });
    }
    private function shouldImport(string $external,string $stock): bool {
        if($stock==='in_stock' || isset($this->knownExternalIds[$external])){$this->knownExternalIds[$external]=true;return true;}
        $this->ignoredUnavailable++;return false;
    }
    private function safeUrl(?string $url): ?string { return $url && in_array(parse_url($url,PHP_URL_SCHEME),['http','https'])?$url:null; }
}
