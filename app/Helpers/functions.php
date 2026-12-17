<?php

use App\Services\LanguageService;
use Carbon\Carbon;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Get the user object from the session
 *
 * @return mixed|null
 */
function get_user()
{
    if (! Session::has('user')) {
        return null;
    }

    return Session::get('user');
}

/**
 * Convert bytes to gigabytes
 *
 * @return string
 */
function bytes_to_gigabytes($value)
{
    return round($value / 1000 ** 3, 2).'GB';
}

/**
 * Get the configured languages on the system
 *
 * @param  string  $language
 * @return array
 */
function getAvailableLanguages($language = 'en')
{
    $languages = [];
    $dirs = glob(base_path('lang/*'));
    foreach ($dirs as $dir) {
        $boom = explode('/', $dir);
        if (strlen($boom[count($boom) - 1]) === 2) {
            $languages[$boom[count($boom) - 1]] = trans('languages.'.$boom[count($boom) - 1], [], $language);
        }
    }

    return $languages;
}

/**
 * Translate to the user language
 *
 * @param  $request
 */
function utrans(string $string, array $variables = [], $request = null): mixed
{
    /** @var LanguageService $languageService */
    $languageService = App::make(LanguageService::class);
    $language = $languageService->getUserLanguage($request);

    return trans($string, $variables, $language);
}

/**
 * Convert expiration date ("12/96") to year and month [12, 96]
 *
 * @returns list<string>
 */
function convertExpirationDateToYearAndMonth(string $date): array
{
    $date = trim($date);
    $boom = explode('/', $date);

    $month = rtrim($boom[0]);
    $year = ltrim($boom[1] ?? '');

    if (strlen($year) == 2) {
        $now = Carbon::now(config('app.timezone'));
        $year = substr((string)$now->year, 0, 2).$year;
    }

    return [$year, $month];
}

/**
 * Make HTML that came from outside the portal safe to print with {!! !!}.
 *
 * Ticket replies arrive from Sonar as HTML and can be written by anyone who
 * emails the ticket. Formatting (paragraphs, lists, links, emphasis) is kept;
 * scripts, event handlers, styles, forms and anything else that could run or
 * disguise content are removed.
 */
function sanitize_html(?string $html): string
{
    static $sanitizer = null;

    $sanitizer ??= new HtmlSanitizer(
        (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowMediaSchemes(['http', 'https'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            // The default cuts input off at 20,000 characters, which a long reply can exceed.
            ->withMaxInputLength(500000)
    );

    return $sanitizer->sanitize((string) $html);
}

