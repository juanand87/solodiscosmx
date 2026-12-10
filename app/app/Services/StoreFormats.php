<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Facades\DB;

class StoreFormats
{
    public function reclassify(Store $store): void
    {
        $changed = [];
        $store->offers()->where('reviewed', false)->whereNull('excluded_reason')
            ->where(fn ($query) => $query->where('format', 'unknown')->orWhere('format_evidence', ProductClassifier::STORE_FORMAT_EVIDENCE))
            ->lockForUpdate()->chunkById(200, function ($offers) use ($store, &$changed) {
                foreach ($offers as $offer) {
                    $source = $offer->source_metadata ?? [];
                    $parsed = app(ProductNormalizer::class)->parse($offer->title, '', 'unknown', $source, $offer->description ?? '', $store->default_format ?? 'unknown');
                    if ($parsed['excluded_reason']) { continue; }
                    if ($offer->format !== $parsed['format']) { $changed[] = $offer->id; }
                    $offer->update(['format' => $parsed['format'], 'format_evidence' => $parsed['format_evidence']]);
                }
            });
        foreach (array_chunk($changed, 500) as $ids) {
            DB::table('offer_price_tracking')->whereIn('offer_id', $ids)
                ->update(['status' => 'closed', 'closed_at' => now(), 'close_reason' => 'format_policy_changed']);
        }
    }
}
