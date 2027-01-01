<?php

namespace App\Console\Commands;

use App\Models\CashSession;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\CashSummaryService;
use App\Services\ServerAccounts;
use App\Services\SyncService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/** For testing, on the Super Admin PC: the demo data of this PC into a shop on the server, and out again. */
class DemoShop extends Command
{
    protected $signature = 'demo:shop {code? : The code of the shop} {--remove : Take the demo data out of the shop again} {--yes : Do not ask}';

    protected $description = 'Send the demo data of this PC to a shop, or remove it from there';

    /** Accounts, settings and the activity log belong to the shop itself. Its expense categories merge by name. */
    private const SKIP = ['users', 'shop_settings', 'expense_categories', 'activity_logs'];

    /** A shop's PC matches these by name. Under the same name it would take the demo's "Box" for its own. */
    private const OWN_NAME = ['units', 'categories', 'brands'];

    private const NUMBERS = ['invoice_no', 'return_no', 'exchange_no', 'quotation_no', 'receipt_no', 'purchase_no', 'order_no', 'request_no', 'entry_no', 'note_no'];

    public function handle(ServerAccounts $server): int
    {
        try {
            $shops = collect($server->shops());
            $shop = $shops->firstWhere('code', $this->argument('code'));

            if (! $shop) {
                $this->error('Give the code of one of these shops:');
                $this->table(['Code', 'Name'], $shops->map(fn ($s) => [$s['code'], $s['name']])->all());

                return self::FAILURE;
            }

            $question = $this->option('remove') ? 'Remove the demo data from' : 'Send the demo data of this PC to';

            if (! $this->option('yes') && ! $this->confirm("{$question} \"{$shop['name']}\" ({$shop['code']})?")) {
                return self::FAILURE;
            }

            return $this->option('remove') ? $this->remove($server, $shop) : $this->send($server, $shop);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function send(ServerAccounts $server, array $shop): int
    {
        $maker = User::where('role', 'super_admin')->whereNotNull('uuid')->value('uuid')
            ?? throw new RuntimeException('Sign in as the Super Admin on this PC first.');
        $accounts = MoneyAccount::whereNotNull('code')->pluck('code', 'uuid')->all();
        $refused = 0;

        foreach (array_diff_key(SyncService::MODELS, array_flip(self::SKIP)) as $table => $class) {
            $sent = 0;

            $class::query()->orderBy('id')->chunk(200, function ($rows) use ($server, $shop, $table, $maker, $accounts, &$sent, &$refused) {
                $rejected = $server->sendDemo($shop['id'], $table, $maker, $accounts, $rows->map(fn ($m) => $this->row($table, $m))->values()->all());
                $sent += $rows->count() - count($rejected);
                $refused += count($rejected);

                foreach (array_slice($rejected, 0, 3) as $r) {
                    $this->warn("{$table}: {$r['reason']}");
                }
            });

            $this->line("{$table}: {$sent}");
        }

        // The shop's accounts keep their own opening balance, so the demo's comes as an entry (always the same uuid)
        $server->sendDemo($shop['id'], 'account_entries', $maker, $accounts, MoneyAccount::whereNotNull('code')->where('opening_balance', '>', 0)->get()
            ->map(fn (MoneyAccount $a) => ['uuid' => (string) Uuid::uuid5($a->uuid, 'demo'), 'money_account_uuid' => $a->uuid, 'user_uuid' => $maker,
                'type' => 'adjustment', 'amount' => $a->opening_balance, 'note' => 'Demo', 'entry_date' => now()->toDateTimeString()])->all());

        $this->info("Done. Refused by the server: {$refused}.");

        return $refused ? self::FAILURE : self::SUCCESS;
    }

    private function remove(ServerAccounts $server, array $shop): int
    {
        $removed = 0;

        do {
            $answer = $server->removeDemo($shop['id']);
            $removed += $answer['removed'];
            $this->line("Removed: {$removed}");
        } while ($answer['more']);

        $this->info('Done. The PCs of the shop remove it with their next syncs.');

        return self::SUCCESS;
    }

    /** @return array<string, mixed> the record as an upload sends it, kept apart from the shop's own records */
    private function row(string $table, Model $model): array
    {
        $row = $model->toSync();

        if (in_array($table, self::OWN_NAME, true)) {
            $row['name'] .= ' (demo)';
        }

        if (isset($row['short_name'])) {
            $row['short_name'] .= ' (demo)';
        }

        if (isset($row['slug'])) {
            $row['slug'] .= '-demo';
        }

        foreach (self::NUMBERS as $column) {
            if (! empty($row[$column])) {
                $row[$column] = 'DEMO-'.$row[$column];
            }
        }

        if ($model instanceof MoneyAccount && $model->code) {
            $row['opening_balance'] = 0;
        }

        // An open day would count as the shop's open day for ever
        if ($model instanceof CashSession && $model->isOpen()) {
            $summary = app(CashSummaryService::class)->forSession($model);
            $row = ['status' => CashSession::STATUS_CLOSED, 'closed_at' => now()->toDateTimeString(), 'closed_by_uuid' => $row['opened_by_uuid'],
                'expected_cash' => $summary['expected'], 'counted_cash' => $summary['expected'], 'difference' => 0]
                + array_intersect_key($summary, $row) + $row;
        }

        return $row;
    }
}
