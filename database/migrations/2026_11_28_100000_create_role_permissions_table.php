<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per (role, permission) the Super Admin has switched on or off.
        // A missing row means "use the default from config/permissions.php".
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 30);
            $table->string('permission', 60);
            $table->boolean('allowed')->default(false);
            $table->timestamps();

            $table->unique(['role', 'permission']);
        });

        // The shop owner is the first admin ever created: make that account the Super Admin.
        // Saved through the model so the role change is queued for cloud sync too.
        if (! User::query()->where('role', 'super_admin')->exists()) {
            $owner = User::query()->where('role', 'admin')->orderBy('id')->first();

            if ($owner) {
                $owner->role = 'super_admin';
                $owner->save();
            }
        }
    }

    public function down(): void
    {
        User::query()->where('role', 'super_admin')->get()->each(function (User $user) {
            $user->role = 'admin';
            $user->save();
        });

        Schema::dropIfExists('role_permissions');
    }
};
