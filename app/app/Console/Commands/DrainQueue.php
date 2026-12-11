<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;

class DrainQueue extends Command {
    protected $signature='queue:drain {--seconds=50 : Duración del ciclo comprobada entre trabajos; el trabajo activo termina antes de salir} {--memory=512 : Memoria PHP en MB; renueva el trabajador al alcanzar el 75 por ciento entre trabajos} {--started-token= : Identificador interno para confirmar el inicio desde el administrador}';
    protected $description='Procesa trabajos pendientes para cron, sin iniciar trabajadores simultáneos';

    public function handle(): int {
        $seconds=filter_var($this->option('seconds'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>3600]]);
        if($seconds===false){$this->error('seconds debe ser un entero entre 1 y 3600.');return self::FAILURE;}
        $memory=filter_var($this->option('memory'),FILTER_VALIDATE_INT,['options'=>['min_range'=>128,'max_range'=>2048]]);
        if($memory===false){$this->error('memory debe ser un entero entre 128 y 2048 MB.');return self::FAILURE;}
        $token=$this->option('started-token');
        if($token!==null && !preg_match('/^[a-f0-9]{32}$/D',$token)){$this->error('Identificador de inicio inválido.');return self::FAILURE;}
        $directory=storage_path('framework');
        if(!is_dir($directory)||!is_writable($directory)){$this->error('storage/framework debe permitir escritura al usuario de PHP.');return self::FAILURE;}
        $lock=fopen($directory.'/queue-worker.lock','c');
        if($lock===false){$this->error('No se pudo abrir el bloqueo del trabajador.');return self::FAILURE;}
        if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);$this->line('Ya hay un trabajador procesando la cola.');return self::SUCCESS;}
        try {
            $limit=ini_get('memory_limit');
            if($limit!=='-1' && ini_parse_quantity($limit)<$memory*1024*1024){
                @ini_set('memory_limit',$memory.'M');
                $effective=ini_get('memory_limit');
                if($effective!=='-1' && ini_parse_quantity($effective)<$memory*1024*1024){
                    $this->error('El hosting no permitió ampliar la memoria PHP a '.$memory.' MB. Ejecuta PHP con -d memory_limit='.$memory.'M o solicita ese límite al hosting.');return self::FAILURE;
                }
            }
            if($token!==null && file_put_contents($directory.'/queue-worker-start.json',json_encode(['token'=>$token,'started_at'=>date(DATE_ATOM)]),LOCK_EX)===false){$this->error('No se pudo confirmar el inicio del trabajador.');return self::FAILURE;}
            // Delayed continuations are temporarily unavailable, not a drained queue.
            // Keep polling until the bounded cycle ends; the OS still releases the lock.
            return $this->call('queue:work',['--max-time'=>$seconds,'--sleep'=>1,'--tries'=>1,'--timeout'=>1800,'--memory'=>(int)floor($memory*.75)]);
        } finally {
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
