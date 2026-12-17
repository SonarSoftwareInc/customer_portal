<?php

describe('bytes_to_gigabytes', function () {
    it('formats nothing as zero gigabytes', function () {
        expect(bytes_to_gigabytes(0))->toBe('0GB');
    });

    it('converts bytes to decimal gigabytes with two decimals', function (int|float $bytes, string $formatted) {
        expect(bytes_to_gigabytes($bytes))->toBe($formatted);
    })->with([
        [1_000_000_000, '1GB'],
        [1_500_000_000, '1.5GB'],
        [123_456_789_000, '123.46GB'],
    ]);
});
