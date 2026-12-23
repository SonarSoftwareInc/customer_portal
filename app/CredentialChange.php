<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The most recent time each contact's portal login was changed through the portal.
 *
 * IDs only ever increase, so they order a login against a change without
 * depending on the clock.
 */
class CredentialChange extends Model
{
    protected $fillable = [
        'contact_id',
    ];

    /**
     * Record that a contact's login changed, and withdraw the reset link that was emailed for the previous one.
     */
    public static function record(int $contactId): int
    {
        return DB::transaction(function () use ($contactId) {
            $change = static::create(['contact_id' => $contactId]);

            static::where('contact_id', $contactId)->where('id', '<', $change->id)->delete();
            PasswordReset::where('contact_id', $contactId)->delete();

            return $change->id;
        });
    }

    public static function latestId(): int
    {
        return (int) static::max('id');
    }

    public static function happenedSince(int $id, int $contactId): bool
    {
        return static::where('contact_id', $contactId)->where('id', '>', $id)->exists();
    }
}
