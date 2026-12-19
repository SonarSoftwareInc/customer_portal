<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A counter per contact that goes up each time the contact's password is changed or reset through the portal.
 * Each session keeps the value it saw at login, and PortalAuth ends a session whose value is out of date.
 *
 * A contact without a row is at version 0, as is a session that logged in before the counter existed, so
 * nobody is logged out until a password actually changes.
 */
class ContactCredentialVersion extends Model
{
    /**
     * Where a session keeps the version it was logged in with.
     */
    public const SESSION_KEY = 'credential_version';

    protected $primaryKey = 'contact_id';

    public $incrementing = false;

    protected $fillable = [
        'contact_id',
    ];

    /**
     * The current version for a contact.
     */
    public static function current(int $contactId): int
    {
        return (int) static::whereKey($contactId)->value('version');
    }

    /**
     * A number that goes up with every password change of any contact. Comparing it before and after a step
     * tells whether any password changed in between, without knowing whose.
     */
    public static function changeCount(): int
    {
        return (int) static::sum('version');
    }

    /**
     * Record a password change for a contact and return the new version.
     */
    public static function bump(int $contactId): int
    {
        // One statement creates or raises the row, so two changes at once cannot both try to create it, and the
        // transaction keeps another change from raising it again before this one reads its own value back.
        return DB::transaction(function () use ($contactId) {
            static::upsert(
                [['contact_id' => $contactId, 'version' => 1]],
                ['contact_id'],
                ['version' => DB::raw('version + 1')]
            );

            return static::current($contactId);
        });
    }
}
