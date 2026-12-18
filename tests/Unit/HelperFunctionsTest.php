<?php

describe('convertExpirationDateToYearAndMonth', function () {
    it('splits a four digit year from the month', function () {
        expect(convertExpirationDateToYearAndMonth('12/2031'))->toBe(['2031', '12']);
    });

    it('tolerates whitespace around the date and the separator', function () {
        expect(convertExpirationDateToYearAndMonth(' 03 / 2029 '))->toBe(['2029', '03']);
    });
});
