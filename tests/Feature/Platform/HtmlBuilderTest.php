<?php

/*
 * html(), the form builder the views use (App\Services\Html, on top of
 * spatie/laravel-html).
 */

/** Give the current request a session holding what a failed submit flashed. */
function platformOldInput(array $input): void
{
    request()->setLaravelSession(session()->driver());
    session()->flashInput($input);
}

it('is the portal\'s builder', function () {
    expect(html())->toBeInstanceOf(App\Services\Html::class);
});

it('shows what was typed into a textarea as text, not as markup', function () {
    platformOldInput(['reply' => '</textarea><script>alert(1)</script>']);

    expect((string) html()->textarea('reply'))
        ->toBe('<textarea name="reply" id="reply">&lt;/textarea&gt;&lt;script&gt;alert(1)&lt;/script&gt;</textarea>');
});

it('escapes the default value of a textarea', function () {
    expect((string) html()->textarea('message', 'Fish & <b>chips</b>'))
        ->toBe('<textarea name="message" id="message">Fish &amp; &lt;b&gt;chips&lt;/b&gt;</textarea>');
});

it('fills a field with what was submitted rather than its default', function () {
    platformOldInput(['name' => 'Grace "G" Hopper']);

    expect((string) html()->text('name', 'Ada Example'))
        ->toBe('<input type="text" name="name" id="name" value="Grace &quot;G&quot; Hopper">');
});

it('shows the default again for a field that was submitted empty', function () {
    platformOldInput(['name' => null, 'country' => null, 'other' => 'x']);

    expect((string) html()->text('name', 'Ada Example'))
        ->toBe('<input type="text" name="name" id="name" value="Ada Example">')
        ->and((string) html()->select('country', ['CA' => 'Canada', 'US' => 'United States'], 'US'))
        ->toContain('<option value="US" selected="selected">United States</option>');
});

it('never puts a submitted password back into the page', function () {
    platformOldInput(['password' => 'hunter2']);

    expect((string) html()->password('password'))->toBe('<input type="password" name="password" id="password">');
});

it('ticks a checkbox from what was submitted', function (?string $submitted, bool $default, bool $ticked) {
    platformOldInput(['auto' => $submitted, 'other' => 'x']);

    $html = (string) html()->checkbox('auto', $default);

    $ticked ? expect($html)->toContain(' checked') : expect($html)->not->toContain(' checked');
})->with([
    'submitted ticked' => ['1', false, true],
    'submitted unticked' => ['0', true, false],
]);

it('opens a form with the session\'s CSRF token', function () {
    request()->setLaravelSession(session()->driver());
    session()->regenerateToken();

    expect((string) html()->form('POST', 'http://localhost/portal/tickets')->open())
        ->toBe('<form method="POST" action="http://localhost/portal/tickets"><input type="hidden" name="_token" value="'.csrf_token().'">');
});
