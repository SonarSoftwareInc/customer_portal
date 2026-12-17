<?php

use App\PasswordPolicy;

it('accepts any password at the lowest required strength', function () {
    systemSetting(['password_strength_required' => 1]);

    expect((new PasswordPolicy)->isPasswordValid('password'))->toBeTrue();
});

it('rejects a weak password at the highest required strength', function () {
    systemSetting(['password_strength_required' => 5]);

    expect((new PasswordPolicy)->isPasswordValid('password'))->toBeFalse();
});

it('accepts a strong password at the highest required strength', function () {
    systemSetting(['password_strength_required' => 5]);

    expect((new PasswordPolicy)->isPasswordValid('correct-horse-battery-staple-91!'))->toBeTrue();
});
