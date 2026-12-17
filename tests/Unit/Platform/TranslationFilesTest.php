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
    'fr/billing.php: payUsingExistingCard',      // lost :card
    'fr/billing.php: paymentToCompany',          // :company_name became ":nom de compagnie"
    'fr/data_usage.php: topOffExplanation',      // :cost became ":Prix"
    'fr/data_usage.php: topOffTotal',            // :cost became ":prix"
    'fr/emails.php: accountCreateBody',          // uses :portal_url, which the portal never fills in
    'fr/validation.php: after',                  // :date became ": date"
    'fr/validation.php: same',                   // :other became ":autres"
];

/**
 * The gaps that existed when this test was written. Remove a line when the
 * translation is added; never add one.
 */
const PLATFORM_KNOWN_MISSING_TRANSLATIONS = [
    'es/billing.php: fccBroadbandFacts',
    'es/billing.php: routingNumberCanada--placeholder',
    'fr/auth.php: password',
    'fr/billing.php: fccBroadbandFacts',
    'fr/errors.php: passwordIsTooWeak',
    'fr/errors.php: ticketNotFound',
    'fr/errors.php: invalidRedirectFlowID',
    'fr/errors.php: noKeyFound',
    'fr/errors.php: invalidSettingsKey',
    'fr/headers.php: autopay',
    'fr/profile.php: name--placeholder',
    'fr/profile.php: emailAddress--placeholder',
    'fr/profile.php: homePhone--placeholder',
    'fr/profile.php: mobilePhone--placeholder',
    'fr/profile.php: workPhone--placeholder',
    'fr/profile.php: fax--placeholder',
    'fr/tickets.php: tips',
    'fr/tickets.php: whenCreatingTicket',
    'fr/tickets.php: beAsDetailed',
    'fr/tickets.php: includeRelevantInfo',
    'fr/tickets.php: neverAskForCredit',
];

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
})->skip('Known bug: seven French texts lost or translated their placeholders (see PLATFORM_KNOWN_BROKEN_PLACEHOLDERS), so customers see a literal ":prix" or no card number.');

it('has no untranslated portal text beyond the known gaps', function () {
    $missing = array_filter(platformMissingTranslations(), fn (string $gap) => ! str_contains($gap, '/validation.php: '));

    expect(array_values(array_diff($missing, PLATFORM_KNOWN_MISSING_TRANSLATIONS)))->toBe([]);
});

it('does not list a gap as known after it was translated', function () {
    expect(array_values(array_diff(PLATFORM_KNOWN_MISSING_TRANSLATIONS, platformMissingTranslations())))->toBe([]);
});

it('has every English text in every language', function () {
    expect(platformMissingTranslations())->toBe([]);
})->skip('Known gap: 21 portal texts (see PLATFORM_KNOWN_MISSING_TRANSLATIONS) and 61 of Laravel\'s validation messages in lang/fr/validation.php have no translation and fall back to English.');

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
})->skip('Known gap: lang/fr/billing.php has routingNumberCanada where English and Spanish use routingNumberCanada--placeholder.');
