<?php
namespace App\Http\Middleware;

use App\Services\WebTraffic;
use Closure;
use Illuminate\Http\Request;

class MeasureWebTraffic
{
    public function handle(Request $request, Closure $next) {
        if (!$request->isMethod('GET') || !$request->routeIs('catalog','album','artists.index','artists.show','public-stores.index','public-stores.show','discounts','discounts.history','rankings','rankings.sample','rankings.statistics','policies.show','feedback.index','contact')) {
            return $next($request);
        }
        $traffic = app(WebTraffic::class);
        if ($traffic->excluded($request)) return $next($request);
        $marker = (string) $request->cookie(WebTraffic::COOKIE, '');
        $confirmed = str_starts_with($marker, now(config('app.timezone'))->toDateString().'.') && str_ends_with($marker, '.ok');
        $request->attributes->set('measure_visit', !$confirmed && !$traffic->automated($request));
        $response = $next($request);
        if ($response->getStatusCode() === 200 && str_contains($response->headers->get('Content-Type',''), 'text/html')) {
            $traffic->record($request, $response);
        }
        return $response;
    }
}
