<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Cache,DB};
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class WebTraffic
{
    public const COOKIE='solodiscos_daily_visit';

    public function excluded(Request $request): bool
    {
        return Auth::guard('web')->check() || Auth::guard('store')->check()
            || preg_match('/prefetch|prerender/i', implode(' ', [
                $request->header('Purpose',''), $request->header('Sec-Purpose',''), $request->header('X-Moz','')
            ]));
    }

    public function automated(Request $request): bool
    {
        return !$request->userAgent() || preg_match(
            '/bot|crawler|spider|headless|slurp|preview|facebookexternalhit|uptime|monitor|curl|wget|python-requests|python-httpx|go-http-client|lighthouse|scrapy|playwright|puppeteer/i',
            $request->userAgent()
        );
    }

    private function increment(string $day, string $column): void
    {
        DB::table('web_traffic_days')->upsert(
            [['day' => $day, $column => 1]], ['day'], [$column => DB::raw($column.' + 1')]
        );
    }

    private function setMarker($response, string $marker): void
    {
        $response->headers->setCookie(Cookie::create(self::COOKIE, $marker,
            now(config('app.timezone'))->endOfDay(), '/', null, request()->isSecure(), true, false, 'lax'));
    }

    public function record(Request $request, $response): void
    {
        $day = now(config('app.timezone'))->toDateString();
        try {
            if ($this->automated($request)) {
                $this->increment($day, 'bot_requests');
                return;
            }
            $marker = (string) $request->cookie(self::COOKIE, '');
            if (!str_starts_with($marker, $day.'.')) {
                // A daily pseudonym keeps simultaneous tabs in the same session together.
                $id = hash_hmac('sha256', $day.'|'.$request->session()->getId(), config('app.key'));
                $this->setMarker($response, $day.'.'.$id);
            }
            if ($this->search($request, $response, $day)) {
                $this->increment($day, 'searches');
            }
        } catch (\Throwable $ignored) {
            // Measurement failures must not interrupt browsing.
        }
    }

    public function confirm(Request $request)
    {
        $now = now(config('app.timezone'));
        $day = $now->toDateString();
        $marker = (string) $request->cookie(self::COOKIE, '');
        if ($this->excluded($request) || $this->automated($request)
            || !preg_match('/^'.preg_quote($day, '/').'\.[a-f0-9]{64}$/D', $marker)) {
            return response()->noContent();
        }
        $key = 'traffic:confirmed:'.$marker;
        if (Cache::add($key, 1, $now->endOfDay()->addHour())) {
            try {
                $this->increment($day, 'confirmed');
            } catch (\Throwable $error) {
                Cache::forget($key);
                throw $error;
            }
        }
        $response = response()->noContent();
        $this->setMarker($response, $marker.'.ok');
        return $response;
    }

    private function search(Request $request,$response,string $day): bool {
        if(!$request->routeIs('catalog','discounts','artists.index','artists.show','public-stores.index','public-stores.show'))return false;
        $term=$request->query('q');
        if(!is_string($term) || (int)$request->query('page',1)!==1)return false;
        $term=Str::lower(trim(preg_replace('/\s+/u',' ',$term)));
        if($term==='' || mb_strlen($term)>150)return false;
        $source=$request->route()->getName();
        $store=$request->route('store');
        $storeId=(int)($store?->id??$request->integer('store_id'));
        $format=in_array($request->input('format'),['cd','vinyl'],true)?$request->input('format'):'';
        $condition=in_array($request->input('condition'),['new','used','unknown'],true)?$request->input('condition'):'';
        $artist=$source==='artists.show'?(string)$request->route('key'):'';
        $signature=hash('sha256',json_encode([$day,$term,$source,$storeId,$artist,$format,$condition],JSON_UNESCAPED_UNICODE));
        // Reopening/reloading the same results, or changing their sort, is not a new
        // submitted query. Distinct terms or filter combinations are always recorded.
        $recent=$request->session()->get('traffic_last_search',[]);
        if(($recent['key']??null)===$signature && ($recent['at']??0)>now()->timestamp-30)return false;
        $content=$response->getOriginalContent();
        $data=$content instanceof \Illuminate\View\View?$content->getData():[];
        $results=$data['publications']??$data['products']??$data['artists']??$data['publicStores']??null;
        $empty=$results instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator?$results->total()===0:($results instanceof \Illuminate\Support\Collection?$results->isEmpty():false);
        DB::table('web_search_days')->upsert([[
            'metric_key'=>$signature,'day'=>$day,'term'=>$term,'source'=>$source,'store_id'=>$storeId,'artist_key'=>$artist,
            'format'=>$format,'condition'=>$condition,'total'=>1,'no_results'=>$empty?1:0,
        ]],['metric_key'],['total'=>DB::raw('total + 1'),'no_results'=>DB::raw('no_results + '.($empty?1:0))]);
        $request->session()->put('traffic_last_search',['key'=>$signature,'at'=>now()->timestamp]);
        return true;
    }

    public function report(array $filters): array {
        $days=DB::table('web_traffic_days')->whereBetween('day',[$filters['from'],$filters['to']])->orderBy('day')->get();
        $searches=DB::table('web_search_days')->whereBetween('day',[$filters['from'],$filters['to']]);
        if(!empty($filters['format']))$searches->where('format',$filters['format']);
        if(!empty($filters['store_id']))$searches->where('store_id',$filters['store_id']);
        return ['days'=>$days,'legacy'=>(int)$days->sum('visitors'),'confirmed'=>(int)$days->sum('confirmed'),'bots'=>(int)$days->sum('bot_requests'),'searches'=>(int)(clone $searches)->sum('total'),
            'no_results'=>(int)(clone $searches)->sum('no_results'),
            'terms'=>(clone $searches)->select('term')->selectRaw('SUM(total) as total, SUM(no_results) as no_results')->groupBy('term')->orderByDesc('total')->orderBy('term')->limit(30)->get(),
            'recent'=>(clone $searches)->orderByDesc('day')->orderByDesc('total')->paginate(30,['*'],'search_page')->withQueryString()];
    }
}
