<?php
namespace App\Services;
use App\Models\Album;
class ProductSeo {
    public function build(Album $album,string $format,string $canonical,string $image):?array {
        $offers=$album->offers->where('format',$format)->where('currency','MXN')->values();if($offers->isEmpty())return null;
        $barcodes=[];$catalogues=[];
        foreach($offers as $offer){
            // Only actual barcode fields identify editions; a store's internal SKU is not a global identifier.
            $source=$offer->source_metadata??[];$barcode=app(ProductIdentifiers::class)->gtin((string)($source['barcode']??''));$barcodes[]=$barcode;
            if(!empty($source['catalog_number']))$catalogues[]=mb_strtoupper(trim($source['catalog_number']));
        }
        $sameEdition=$offers->count()===1||(!in_array(null,$barcodes,true)&&count(array_unique($barcodes))===1&&count(array_unique($catalogues))<=1&&$offers->pluck('condition')->unique()->count()===1);
        if(!$sameEdition)return null;
        $offers=$offers->sortBy('price')->unique('store_id')->values();$first=$offers->first();
        $image=$offers->firstWhere('image','!=',null)?->image;if(!$image)return null;
        $product=['@type'=>'Product','@id'=>$canonical.'#product','name'=>$album->artist.' — '.$album->title.' · '.($format==='cd'?'CD':'Vinilo'),'url'=>$canonical,'image'=>$image,'description'=>'Compara esta publicación musical y sus precios en SoloDiscos. La compra se realiza en la tienda de origen.'];
        if($barcodes[0])$product['gtin14']=$barcodes[0];
        $condition=['new'=>'https://schema.org/NewCondition','used'=>'https://schema.org/UsedCondition'][$first->condition]??null;
        if($offers->count()===1){
            $product['offers']=['@type'=>'Offer','url'=>$first->url,'priceCurrency'=>'MXN','price'=>round((float)$first->price,2),'availability'=>'https://schema.org/InStock','seller'=>['@type'=>'Organization','name'=>$first->store->name,'url'=>$first->store->url]];
            if($condition)$product['offers']['itemCondition']=$condition;
        }else $product['offers']=['@type'=>'AggregateOffer','url'=>$canonical,'priceCurrency'=>'MXN','lowPrice'=>round((float)$offers->min('price'),2),'highPrice'=>round((float)$offers->max('price'),2),'offerCount'=>$offers->count()];
        return $product;
    }
}
