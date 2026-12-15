<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/**
 * A heading expenses are filed under (Rent, Electricity...). Expenses keep the category's name, not its id,
 * so a category that is already used can only be switched off, never renamed or deleted.
 */
class ExpenseCategory extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['name', 'is_active'];
    public const NATURAL_KEY = ['name'];

    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * The same name gets the same uuid on every PC, so two PCs that both add "Rent" create one category
     * on the server instead of two.
     */
    public static function uuidFor(string $name): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'pos:expense-category:' . mb_strtolower(trim($name)))->toString();
    }

    /** Creates a category with its name-based uuid (a random one if a renamed category already holds it). */
    public static function createNamed(string $name, bool $active = true): self
    {
        $name = trim($name);
        $uuid = static::uuidFor($name);

        $category = new static(['name' => $name, 'is_active' => $active]);
        $category->uuid = static::query()->where('uuid', $uuid)->exists() ? null : $uuid;
        $category->save();

        return $category;
    }

    /** Finds a category by name, ignoring case and outer spaces. */
    public static function findByName(string $name): ?self
    {
        return static::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Whether any expense (on this PC or synced from another) is filed under this category. */
    public function isUsed(): bool
    {
        return AccountEntry::query()->where('category', $this->getOriginal('name') ?? $this->name)->exists();
    }
}
