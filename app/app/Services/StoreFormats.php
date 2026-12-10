<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Facades\DB;

class StoreFormats
{
    public function parse(Store $store, string $title, string $metadata = '', array $source = [], string $description = ''): array
    {
        $mode=$store->default_format??'unknown';
        unset($source['store_category_format'],$source['defer_category_format']);
        if($mode!=='category')return app(ProductNormalizer::class)->parse($title,$metadata,'unknown',$source,$description,$mode);

        $categories=app(CategoryConditions::class);
        $keys=$categories->categoryKeys($source);
        if($keys||isset($source['categories']))$source['categories']=$keys;
        // Categories still participate in exclusions, but their format is resolved in step 2.
        if($source)$source['defer_category_format']=true;
        $parsed=app(ProductNormalizer::class)->parse($title,$metadata,'unknown',$source,$description);
        if($parsed['excluded_reason'] || $parsed['format']!=='unknown' || $parsed['format_evidence']===ProductClassifier::CONFLICT_EVIDENCE)return $parsed;

        $cd=(bool)array_intersect($keys,$categories->rules($store->cd_format_categories));
        $vinyl=(bool)array_intersect($keys,$categories->rules($store->vinyl_format_categories));
        if($cd&&$vinyl)return array_replace($parsed,['format_evidence'=>ProductClassifier::CATEGORY_CONFLICT_EVIDENCE]);
        if($cd||$vinyl)return array_replace($parsed,['format'=>$cd?'cd':'vinyl','format_evidence'=>ProductClassifier::CATEGORY_FORMAT_EVIDENCE]);

        $fallback=$store->category_format_fallback??'unknown';
        if(in_array($fallback,['cd','vinyl'],true))return array_replace($parsed,['format'=>$fallback,'format_evidence'=>ProductClassifier::CATEGORY_FALLBACK_EVIDENCE]);
        return $parsed;
    }

    public function reclassify(Store $store): void
    {
        $changed = [];
        $managedEvidence=[ProductClassifier::STORE_FORMAT_EVIDENCE,ProductClassifier::CATEGORY_FORMAT_EVIDENCE,ProductClassifier::CATEGORY_CONFLICT_EVIDENCE,ProductClassifier::CATEGORY_FALLBACK_EVIDENCE];
        $store->offers()->where('reviewed', false)->whereNull('excluded_reason')
            ->when($store->default_format!=='category',fn($query)=>$query->where(fn($query)=>$query->where('format','unknown')->orWhereIn('format_evidence',$managedEvidence)))
            ->lockForUpdate()->chunkById(200, function ($offers) use ($store, $managedEvidence, &$changed) {
                foreach ($offers as $offer) {
                    $source = $offer->source_metadata ?? [];
                    $parsed = $this->parse($store,$offer->title,'',$source,$offer->description??'');
                    if ($parsed['excluded_reason']) { continue; }
                    if($parsed['format']==='unknown' && $offer->format!=='unknown' && !in_array($offer->format_evidence,$managedEvidence,true) && !in_array($parsed['format_evidence'],[ProductClassifier::CATEGORY_CONFLICT_EVIDENCE,ProductClassifier::CONFLICT_EVIDENCE],true))continue;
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
