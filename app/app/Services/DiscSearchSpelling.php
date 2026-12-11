<?php
namespace App\Services;
use App\Models\Album;
use Illuminate\Support\Str;
class DiscSearchSpelling {
    private function key(string $value):string {return preg_replace('/[^a-z0-9]+/','',strtolower(Str::ascii($value)));}
    private function candidates(string $needle,array $values):array {
        $key=$this->key($needle);if(strlen($key)<4)return [];
        $scored=[];$max=min(3,max(1,(int)floor(strlen($key)*.22)));
        foreach($values as $value){$other=$this->key($value);if(abs(strlen($key)-strlen($other))>$max)continue;$distance=levenshtein($key,$other);if($distance<=$max)$scored[$value]=$distance;}
        asort($scored);if(!$scored)return [];$best=reset($scored);
        return array_keys(array_filter($scored,fn($score)=>$score===$best));
    }
    public function resolve(array $intent):array {
        $choices=[];$corrections=[];
        foreach(['artist','album'] as $field){
            if(empty($intent[$field]))continue;
            // Candidate names come only from publicly available offers; never expose private catalogue titles.
            $query=Album::whereHas('offers',fn($q)=>$q->available()->where('currency','MXN'));
            $column=$field==='artist'?'artist':'title';
            if($field==='album'&&!empty($intent['artist']))$query->where('artist',$intent['artist']);
            $values=$query->distinct()->orderBy($column)->limit(20000)->pluck($column)->all();
            $exact=array_values(array_filter($values,fn($v)=>$this->key($v)===$this->key($intent[$field])));
            if($exact){$intent[$field]=$exact[0];continue;}
            // Keep intentional partial searches such as "Dark Side" unchanged.
            if(collect($values)->contains(fn($v)=>str_contains($this->key($v),$this->key($intent[$field]))))continue;
            $matches=$this->candidates($intent[$field],$values);
            if(count($matches)===1){$corrections[]=$intent[$field].' → '.$matches[0];$intent[$field]=$matches[0];}
            elseif(count($matches)>1){foreach(array_slice($matches,0,5) as $match)$choices[]=['label'=>$match,'filters'=>array_replace($intent,[$field=>$match])];return ['filters'=>$intent,'choices'=>$choices,'question'=>$field==='artist'?'Encontré varios artistas con nombres parecidos. ¿A cuál te refieres?':'Encontré varios títulos parecidos. ¿Cuál buscas?','corrections'=>$corrections];}
        }
        return ['filters'=>$intent,'choices'=>[],'question'=>null,'corrections'=>$corrections];
    }
}
