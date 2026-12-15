<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The "stable" image renames this table back to password_resets. A portal that
     * went from "next" to "stable" and back to "next" kept the old name, because the
     * earlier rename migrations were already recorded as run, and password resets
     * failed. This renames the table forward once more on those portals.
     */
    public function up(): void
    {
        if (Schema::hasTable('password_resets') && ! Schema::hasTable('password_reset_tokens')) {
            Schema::rename('password_resets', 'password_reset_tokens');
        }
    }

    /**
     * Reverse the migrations.
     *
     * Nothing to undo: the application only works with password_reset_tokens.
     */
    public function down(): void
    {
        //
    }
};
