<?php

use App\Http\Requests\LookupEmailRequest;

/*
 * The Feature tests of POST /register swap this request for one without the
 * DNS lookup, because they must not depend on a network. This guards the rule
 * they bypass.
 */
it('requires an email address whose domain is checked against DNS', function () {
    $rules = explode('|', (new LookupEmailRequest())->rules()['email']);

    expect($rules)->toContain('required')
        ->and($rules)->toContain('email:rfc,dns');
});
