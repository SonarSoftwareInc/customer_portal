<?php

/*
 * Settings for laravellux/html, which renders the Form:: helpers used in the views.
 *
 * By default it leaves out attributes with an empty value, so a field whose value is 0 would be rendered blank.
 * The entries below keep the value attribute on the input types the portal uses, as laravelcollective/html did.
 */
return [
    'ignore_empty_attributes' => [
        'all' => [
            'disabled',
            'checked',
        ],
        'option' => ['value'],
        // Never output the value of a password field: see the warning in the package's own config.
        'password' => ['value'],
        'placeholder' => ['value'],
        'text' => ['value'],
        'tel' => ['value'],
        'email' => ['value'],
        'number' => ['value'],
        'hidden' => ['value'],
    ],
];
