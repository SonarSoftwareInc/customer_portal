<?php

namespace App\Services;

use Spatie\Html\Html as SpatieHtml;

/**
 * The form builder behind html(), with two changes to spatie/laravel-html
 * that keep forms working the way they did under laravelcollective/html.
 */
class Html extends SpatieHtml
{
    /**
     * spatie/laravel-html writes a textarea's value into the page as HTML.
     * Escape it, so that what a customer typed is shown as text and never
     * run as markup.
     */
    public function textarea($name = null, $value = null)
    {
        return parent::textarea($name)->text($this->old($name, $value));
    }

    /**
     * A field that was sent empty comes back from a failed submit as null.
     * Show the field's default again in that case, where spatie/laravel-html
     * would show nothing.
     */
    protected function old($name, $value = null)
    {
        return parent::old($name, $value) ?? $value;
    }
}
