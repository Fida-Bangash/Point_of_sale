<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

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
}