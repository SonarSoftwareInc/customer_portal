<?php

use Carbon\Carbon;

it('expands a two digit expiration year into the current century', function () {
    Carbon::setTestNow('2026-06-15 12:00:00');

    expect(convertExpirationDateToYearAndMonth('12/31'))->toBe(['2031', '12']);
});

it('lists the languages that have a translation directory', function () {
    $languages = getAvailableLanguages();

    expect($languages)->toHaveKey('en')
        ->and(array_keys($languages))->each->toHaveLength(2);
});
