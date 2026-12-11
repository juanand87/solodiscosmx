<?php
namespace App\Jobs;
use App\Models\ScrapeRun;
use App\Services\CatalogImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;
class ScrapeStore implements ShouldQueue {
    use Queueable;
    public int $timeout=1800;
    public int $tries=1;
    public function __construct(public int $runId) {}
    public function handle(CatalogImporter $importer): void {
        $run=ScrapeRun::findOrFail($this->runId);
        if ($run->status==='queued') {
            $importer->run($run);
            // A delayed continuation looks empty to queue:work --stop-when-empty,
            // which exits before the next batch becomes available. Keep it ready;
            // the importer's per-page pauses still pace requests to the store.
            $run->refresh();
            if ($run->status === 'queued') {
                $minutes = [1=>1, 2=>3, 3=>10][$run->continuation_state['mixup_retries'] ?? $run->continuation_state['connection_retries'] ?? 0] ?? 0;
                $seconds=$run->continuation_state['musiclab_retry_after']??($minutes*60);
                self::dispatch($run->id)->delay(now()->addSeconds($seconds));
            }
        }
    }
    public function failed(?Throwable $e): void { ScrapeRun::whereKey($this->runId)->update(['status'=>'failed','finished_at'=>now(),'message'=>'Trabajo interrumpido o tiempo máximo excedido. Puedes volver a ejecutarlo.']); }
}
