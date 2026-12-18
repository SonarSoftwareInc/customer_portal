<?php

namespace App\Services;

use App\UsernameLanguage;
use Illuminate\Support\Facades\Lang;

class LanguageService
{
    private $language = null;

    private $foundOverride = false;

    /**
     * The codes of the languages the portal has translations for, as keys.
     *
     * @var array<string, true>|null
     */
    private static ?array $languageCodes = null;

    public function __construct()
    {
        $language = Lang::getLocale();
        $user = get_user();
        if ($user) {
            $usernameLanguage = UsernameLanguage::where('username', '=', $user->username)->first();
            if ($usernameLanguage && self::isAvailable($usernameLanguage->language)) {
                $this->foundOverride = true;
                $language = $usernameLanguage->language;
            }
        }
        $this->language = $language;
    }

    /**
     * @param $request - Pass in the request to optionally load from the cookie
     */
    public function getUserLanguage($request = null): ?string
    {
        $cookieLanguage = $request ? $request->cookie('language') : null;
        if ($this->foundOverride === false && self::isAvailable($cookieLanguage)) {
            return $cookieLanguage;
        }

        return $this->language;
    }

    /**
     * Whether the portal has a translation in this language. trans() uses the language as part of
     * a file path, so a value from outside, such as a cookie, must pass this check first.
     */
    public static function isAvailable(mixed $language): bool
    {
        self::$languageCodes ??= array_fill_keys(array_keys(getAvailableLanguages()), true);

        return is_string($language) && isset(self::$languageCodes[$language]);
    }
}
