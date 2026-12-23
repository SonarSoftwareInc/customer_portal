<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use Throwable;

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
    public static function record(int $contactId): void
    {
        DB::transaction(function () use ($contactId) {
            $change = static::create(['contact_id' => $contactId]);

            static::where('contact_id', $contactId)->where('id', '<', $change->id)->delete();
            PasswordReset::where('contact_id', $contactId)->delete();
        });
    }

    /**
     * Record a change that Sonar has already accepted, so it is too late to fail. When the database cannot be written
     * to, the change is noted in the cache instead and recorded the next time the contact's login is checked.
     */
    public static function recordOrDefer(int $contactId): void
    {
        try {
            static::record($contactId);
        } catch (Throwable $e) {
            report($e);
            rescue(fn () => Cache::forever(self::deferredKey($contactId), true));
        }
    }

    /**
     * Record a change that failed, unless Sonar refused it. When the answer was lost, Sonar may have made the change.
     *
     * @return bool whether Sonar may have made it
     */
    public static function recordUnlessRefused(int $contactId, Throwable $failure): bool
    {
        // The framework throws these two with the reason Sonar gave, or with a message of its own that starts like this.
        $refused = ($failure instanceof ApiException || $failure instanceof InvalidArgumentException)
            && ! str_starts_with($failure->getMessage(), 'The Sonar API ');

        if ($refused) {
            return false;
        }

        static::recordOrDefer($contactId);

        return true;
    }

    /**
     * Record the change that recordOrDefer() could not, if there is one.
     *
     * @return bool whether there was one
     */
    public static function recordDeferred(int $contactId): bool
    {
        if (! Cache::has(self::deferredKey($contactId))) {
            return false;
        }

        static::record($contactId);
        Cache::forget(self::deferredKey($contactId));

        return true;
    }

    public static function latestId(): int
    {
        return (int) static::max('id');
    }

    public static function happenedSince(int $id, int $contactId): bool
    {
        static::recordDeferred($contactId);

        return static::where('contact_id', $contactId)->where('id', '>', $id)->exists();
    }

    private static function deferredKey(int $contactId): string
    {
        return "credential_change_deferred.$contactId";
    }
}
