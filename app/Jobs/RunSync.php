<?php

namespace App\Jobs;

use App\Services\BackgroundSync;
use App\Services\SyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One sync in the desktop app's background worker, so the pages never wait for the internet. */
class RunSync implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $runId) {}

    public function handle(SyncService $sync): void
    {
        BackgroundSync::started($this->runId);

        $sent = $received = 0;

        try {
            // Keep going while there is still data to send
            for ($i = 0; $i < 20; $i++) {
                $result    = $sync->run();
                $sent     += $result['sent'] ?? 0;
                $received += $result['received'] ?? 0;

                if ($result['status'] !== 'ok' || empty($result['sent'])) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $result = ['status' => 'error', 'message' => $e->getMessage()];
        }

        BackgroundSync::finished($this->runId, ['sent' => $sent, 'received' => $received] + $result);
    }
}
