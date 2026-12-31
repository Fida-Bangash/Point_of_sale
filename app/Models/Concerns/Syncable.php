<?php

namespace App\Models\Concerns;

use App\Services\SyncService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

trait Syncable
{
    public static function bootSyncable(): void
    {
        static::creating(fn ($m) => $m->uuid ??= (string) Str::uuid());
        static::saved(function ($m) {
            if (! $m->savedChangeNeedsSync()) {
                return;
            }

            SyncService::queue($m->getTable(), $m->uuid, 'upsert');
            $m->queueRequiredParents();
        });
        static::deleted(fn ($m) => SyncService::queue($m->getTable(), $m->uuid, 'delete'));
    }

    /** False when the save only touched something that is not shared through this record. */
    protected function savedChangeNeedsSync(): bool
    {
        return true;
    }

    public function syncRelations(): array
    {
        return [];
    }

    /**
     * Foreign keys (from syncRelations) whose parent must already exist on this PC. If the parent has not
     * arrived yet the record is not saved with an empty key: it throws, waits and is retried later.
     */
    protected function requiredSyncParents(): array
    {
        return [];
    }

    /** Required parents whose column may be empty: when such a parent is gone for good, it is left empty. */
    protected function optionalSyncParents(): array
    {
        return [];
    }

    /**
     * A new record (or one pointing at a different parent) takes its required parents along to the server,
     * so the shop's other PCs can always store it. Parents that were uploaded long ago are simply sent again.
     */
    protected function queueRequiredParents(): void
    {
        $required = $this->requiredSyncParents();

        if ($required === []) {
            return;
        }

        foreach ($this->syncRelations() as $fk => [$class, $key]) {
            if (! in_array($fk, $required, true) || ! $this->{$fk}) {
                continue;
            }

            if (! $this->wasRecentlyCreated && ! $this->wasChanged($fk)) {
                continue;
            }

            $uuid = $class::whereKey($this->{$fk})->value('uuid');

            if ($uuid) {
                SyncService::queue((new $class)->getTable(), $uuid, 'upsert');
            }
        }
    }

    public function toSync(): array
    {
        $raw = $this->getAttributes();
        $data = [
            'uuid' => $this->uuid,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];

        foreach (static::SYNC_COLUMNS as $c) {
            $data[$c] = $raw[$c] ?? null;
        }

        foreach ($this->syncRelations() as $fk => [$class, $key]) {
            $data[$key] = $this->{$fk} ? $class::whereKey($this->{$fk})->value('uuid') : null;
        }

        return $data;
    }

    public static function applyFromServer(array $row, bool $remote = false, bool $fallbackParents = false): void
    {
        $m = static::where('uuid', $row['uuid'])->first();

        if ($m && defined(static::class.'::APPEND_ONLY') && static::APPEND_ONLY) {
            return;
        }

        // Default rows made by a migration (such as the Unit "Box") have another uuid on the server:
        // find them by name and give them the server's uuid
        if (! $m && defined(static::class.'::NATURAL_KEY')) {
            $m = static::query()->where(function ($q) use ($row) {
                foreach (static::NATURAL_KEY as $c) {
                    $q->orWhere($c, $row[$c] ?? null);
                }
            })->first();
        }

        $m ??= new static;
        $m->uuid = $row['uuid'];

        foreach (static::SYNC_COLUMNS as $c) {
            // A column the sender does not know yet (an older server or PC) keeps its value here,
            // or the table's default on a new row, instead of being wiped to NULL.
            if (array_key_exists($c, $row)) {
                $m->{$c} = $row[$c];
            }
        }

        $required = $m->requiredSyncParents();

        foreach ($m->syncRelations() as $fk => [$class, $key]) {
            if ($m->exists && ! array_key_exists($key, $row)) {
                continue;   // the sender does not know this link yet (older server or PC): keep it
            }

            $parentId = ! empty($row[$key]) ? $class::where('uuid', $row[$key])->value('id') : null;

            if ($parentId === null && ! empty($row[$key]) && in_array($fk, $required, true)) {
                $optional = in_array($fk, $m->optionalSyncParents(), true);

                // Only when the server confirmed that the parent does not exist anywhere (see SyncService):
                // store the record with a stand-in parent (or none, if the column may be empty) instead of
                // keeping it invisible for ever.
                if ($fallbackParents && ! $optional) {
                    $parentId = method_exists($class, 'syncFallbackId')
                        ? $class::syncFallbackId()
                        : $class::orderBy('id')->value('id');
                }

                if ($parentId === null && ! ($fallbackParents && $optional)) {
                    throw new \RuntimeException(
                        'Waiting for '.class_basename($class).' '.$row[$key].' to arrive on this PC.'
                    );
                }

                Log::warning('Sync: '.class_basename(static::class).' '.$row['uuid']
                    .' saved without its '.class_basename($class).' '.$row[$key].' (not on the server). Please check it.');
            }

            $m->{$fk} = $parentId;
        }

        $m->timestamps = false;
        $m->created_at = $row['created_at'];
        $m->updated_at = $row['updated_at'];
        // Arrived from another PC: flag it so this PC's cash drawer never counts it.
        if ($remote && method_exists($m, 'markRemote')) {
            $m->markRemote();
        }

        $m->saveQuietly();
    }
}
