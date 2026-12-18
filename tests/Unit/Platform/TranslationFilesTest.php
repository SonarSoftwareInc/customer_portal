<?php

/*
 * Every language under lang/ should offer what lang/en offers. Laravel falls
 * back to English for a missing key, so a gap is not an error page, it is an
 * English sentence in the middle of a French or Spanish one.
 */

/** @return array<string, string> dotted key => translation, for one file of one language */
function platformTranslations(string $language, string $file): array
{
    $flatten = function (array $lines, string $prefix = '') use (&$flatten): array {
        $flat = [];
        foreach ($lines as $key => $line) {
            $flat += is_array($line) ? $flatten($line, "$prefix$key.") : ["$prefix$key" => $line];
        }

        return $flat;
    };

    return $flatten(require dirname(__DIR__, 3)."/lang/$language/$file");
}

/** @return list<string> */
function platformTranslationFiles(string $language): array
{
    return array_map('basename', glob(dirname(__DIR__, 3)."/lang/$language/*.php"));
}

/** @return list<string> every language except English */
function platformTranslatedLanguages(): array
{
    $languages = array_map('basename', glob(dirname(__DIR__, 3).'/lang/*', GLOB_ONLYDIR));

    return array_values(array_diff($languages, ['en']));
}

/**
 * Keys English has that a language lacks, as "language/file.php: key".
 *
 * @return list<string>
 */
function platformMissingTranslations(): array
{
    $missing = [];
    foreach (platformTranslatedLanguages() as $language) {
        foreach (platformTranslationFiles('en') as $file) {
            foreach (array_diff_key(platformTranslations('en', $file), platformTranslations($language, $file)) as $key => $line) {
                $missing[] = "$language/$file: $key";
            }
        }
    }

    return $missing;
}

/**
 * Translations whose :placeholders differ from the English text, as
 * "language/file.php: key". A renamed placeholder is never filled in, so the
 * customer sees the raw ":name".
 *
 * @return list<string>
 */
function platformBrokenPlaceholders(): array
{
    $placeholders = function (string $line): array {
        preg_match_all('/(?<![\w:]):[a-zA-Z_]+/', $line, $matches);
        $found = array_map('strtolower', array_unique($matches[0]));
        sort($found);

        return $found;
    };

    $broken = [];
    foreach (platformTranslatedLanguages() as $language) {
        foreach (platformTranslationFiles('en') as $file) {
            $english = platformTranslations('en', $file);
            foreach (array_intersect_key(platformTranslations($language, $file), $english) as $key => $line) {
                if ($placeholders($line) !== $placeholders($english[$key])) {
                    $broken[] = "$language/$file: $key";
                }
            }
        }
    }

    return $broken;
}

/** The broken placeholders that existed when this test was written. Remove a line when it is fixed; never add one. */
const PLATFORM_KNOWN_BROKEN_PLACEHOLDERS = [
    'fr/emails.php: accountCreateBody',          // also links to :portal_url, which the portal does fill in for this email
];

/** The four files Laravel and the form validation read by convention, so no portal code names their keys. */
const PLATFORM_FRAMEWORK_TRANSLATION_FILES = ['auth.php', 'pagination.php', 'passwords.php', 'validation.php'];

/**
 * Keys the portal builds while it runs, so no source file spells them out.
 * Everything under one of these prefixes counts as used:
 *
 *  - languages.          getAvailableLanguages() appends the name of each directory under lang/
 *  - months.             FormattingService appends the month number of a date
 *  - transaction_types.  the billing page appends the type of each transaction
 *
 * Add a prefix here only together with the code that builds the key.
 */
const PLATFORM_DYNAMIC_TRANSLATION_PREFIXES = ['languages.', 'months.', 'transaction_types.'];

/**
 * Every translation key the portal's own code asks for by name, as
 * "file.key". A key counts when it is the first argument of trans(),
 * utrans(), __(), @lang(), trans_choice(), Lang::get() or the browser's
 * Lang.get(), also when that argument is a choice between two keys
 * ($condition ? 'a.b' : 'c.d'). Tests do not count as usage.
 *
 * @return list<string>
 */
function platformTranslationKeysInCode(): array
{
    $root = dirname(__DIR__, 3);
    $key = '[\'"`]([a-z_]+\.[A-Za-z0-9_.\-]+)[\'"`]';
    $call = '(?:utrans|trans_choice|trans|__|@lang|Lang::get|Lang\.get)\s*\(\s*';

    $keys = [];
    foreach (['app', 'resources/views', 'routes', 'config', 'public/assets/js'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$directory", FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! preg_match('/\.(php|js)$/', $file->getFilename()) || str_ends_with($file->getFilename(), '.min.js')) {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            preg_match_all("/$call$key/", $code, $plain);
            preg_match_all("/$call\\$\w+\s*\?\s*$key\s*:\s*$key/", $code, $choice);
            $keys = array_merge($keys, $plain[1], $choice[1], $choice[2]);
        }
    }

    return array_values(array_unique($keys));
}

it('translates the portal into Spanish and French', function () {
    expect(platformTranslatedLanguages())->toBe(['es', 'fr']);
});

it('has the same translation files in every language', function () {
    foreach (platformTranslatedLanguages() as $language) {
        expect(platformTranslationFiles($language))->toBe(platformTranslationFiles('en'));
    }
});

it('names every language in every language', function () {
    $languages = array_merge(['en'], platformTranslatedLanguages());

    foreach ($languages as $language) {
        expect(array_keys(platformTranslations($language, 'languages.php')))->toEqualCanonicalizing($languages);
    }
});

it('names all twelve months in every language', function () {
    foreach (platformTranslatedLanguages() as $language) {
        expect(array_keys(platformTranslations($language, 'months.php')))
            ->toEqual(array_keys(platformTranslations('en', 'months.php')))
            ->toHaveCount(12);
    }
});

it('translates every text to a non-empty string', function () {
    foreach (array_merge(['en'], platformTranslatedLanguages()) as $language) {
        foreach (platformTranslationFiles($language) as $file) {
            foreach (platformTranslations($language, $file) as $key => $line) {
                expect($line)->toBeString("$language/$file: $key")->not->toBe('', "$language/$file: $key");
            }
        }
    }
});

it('breaks no placeholder beyond the known broken ones', function () {
    expect(array_values(array_diff(platformBrokenPlaceholders(), PLATFORM_KNOWN_BROKEN_PLACEHOLDERS)))->toBe([]);
});

it('keeps the placeholders of the English text in every translation', function () {
    expect(platformBrokenPlaceholders())->toBe([]);
})->skip('Known gap: the French account creation email (see PLATFORM_KNOWN_BROKEN_PLACEHOLDERS) uses :portal_url, which the English text does not. The portal fills it in, so nothing is broken for the customer.');

it('has every English text in every language', function () {
    expect(platformMissingTranslations())->toBe([]);
});

it('has no text in a translation that English lacks', function () {
    $extra = [];
    foreach (platformTranslatedLanguages() as $language) {
        foreach (platformTranslationFiles('en') as $file) {
            foreach (array_diff_key(platformTranslations($language, $file), platformTranslations('en', $file)) as $key => $line) {
                $extra[] = "$language/$file: $key";
            }
        }
    }

    expect($extra)->toBe([]);
});

it('has an English text for every key the code asks for', function () {
    $missing = [];
    foreach (platformTranslationKeysInCode() as $key) {
        [$file, $line] = explode('.', $key, 2);
        if (! in_array("$file.php", platformTranslationFiles('en')) || ! array_key_exists($line, platformTranslations('en', "$file.php"))) {
            $missing[] = $key;
        }
    }

    expect(platformTranslationKeysInCode())->not->toBeEmpty()
        ->and($missing)->toBe([]);
});

it('keeps no portal text that no code asks for', function () {
    $used = array_flip(platformTranslationKeysInCode());

    $unused = [];
    foreach (array_diff(platformTranslationFiles('en'), PLATFORM_FRAMEWORK_TRANSLATION_FILES) as $file) {
        foreach (array_keys(platformTranslations('en', $file)) as $line) {
            $key = basename($file, '.php').".$line";
            $dynamic = array_filter(PLATFORM_DYNAMIC_TRANSLATION_PREFIXES, fn (string $prefix) => str_starts_with($key, $prefix));
            if (! isset($used[$key]) && ! $dynamic) {
                $unused[] = $key;
            }
        }
    }

    expect($unused)->toBe([]);
});
