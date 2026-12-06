<?php

namespace App\Support;

use App\Services\SyncService;
use Illuminate\Support\Facades\DB;

/**
 * Who is this PC inside its shop?
 *
 * - role: "office" (admin / manager / stock PC) or "counter" (cashier PC). The server decides it when the
 *   PC first signs in, and it decides what this PC may upload (see config sync.office_only).
 * - code: a short letter (A, B, ...) unique inside the shop. It is part of every document number
 *   (INV-A-20261207-0001) so two PCs can never create the same invoice number.
 */
final class DeviceIdentity
{
    public const OFFICE  = 'office';
    public const COUNTER = 'counter';

    public static function role(): string
    {
        return SyncService::get('device_role') === self::COUNTER ? self::COUNTER : self::OFFICE;
    }

    public static function isCounter(): bool
    {
        return self::role() === self::COUNTER;
    }

    public static function code(): ?string
    {
        $code = trim((string) SyncService::get('device_code'));

        return $code !== '' ? $code : null;
    }

    /** "A-" for PC A, an empty string for a PC that has not been given a code yet. */
    public static function tag(): string
    {
        $code = self::code();

        return $code === null ? '' : $code . '-';
    }

    /** Whether this PC uploads changes of the given table. A counter PC never uploads master data. */
    public static function pushes(string $table): bool
    {
        return ! self::isCounter() || ! in_array($table, config('sync.office_only', []), true);
    }

    /** Store what the server told us about this PC ({role, code}). */
    public static function apply(?array $device): void
    {
        if (! $device) {
            return;
        }

        if (in_array($device['role'] ?? null, [self::OFFICE, self::COUNTER], true)) {
            SyncService::put('device_role', $device['role']);

            // A counter PC must not try to upload master data it may have queued earlier.
            if ($device['role'] === self::COUNTER) {
                DB::table('sync_queue')->whereIn('table_name', config('sync.office_only', []))->delete();
            }
        }

        if (! empty($device['code']) && is_string($device['code'])) {
            SyncService::put('device_code', $device['code']);
        }
    }
}
