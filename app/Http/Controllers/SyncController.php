<?php

namespace App\Http\Controllers;

use App\Services\BackgroundSync;
use App\Services\SyncService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    public function index()
    {
        return view('pages.sync', [
            'pending' => DB::table('sync_queue')->where('tries', '<', 10)->count(),
            'failed'  => DB::table('sync_queue')->where('tries', '>=', 10)->count(),
            'last'    => SyncService::get('last_sync_at'),
            'url'     => SyncService::get('sync_url'),
            'pull'    => SyncService::pullStatus(),
            'role'    => DeviceIdentity::role(),
            'code'    => DeviceIdentity::code(),
        ]);
    }

    public function settings(Request $r, SyncService $s)
    {
        $d = $r->validate(['url' => ['required', 'url'], 'token' => ['required', 'string']]);
        $s->saveSettings($d['url'], $d['token']);

        return back()->with('status', 'Sync settings saved.');
    }

    public function run(SyncService $s)
    {
        return response()->json(BackgroundSync::start($s));
    }

    /** "Upload the catalogue again": for the office PC that has products the other PCs are missing. */
    public function requeue(SyncService $s)
    {
        $queued = SyncService::requeueCatalogue();

        return response()->json(BackgroundSync::start($s) + ['queued' => $queued]);
    }

    /** What is not syncing, for the warning bar. Open to every signed-in user (a cashier needs to see it too). */
    public function status(Request $r)
    {
        // ?run=: is that background sync done? null while it is still going
        if (is_string($run = $r->query('run'))) {
            return response()->json(['result' => BackgroundSync::result($run)]);
        }

        return response()->json(SyncService::problems());
    }

    /** "Retry": give stuck records a fresh start and sync right away. Harmless, so any signed-in user may press it. */
    public function retry(SyncService $s)
    {
        SyncService::resetStuck();

        return response()->json(BackgroundSync::start($s) + ['problems' => SyncService::problems()]);
    }
}