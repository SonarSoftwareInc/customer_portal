<?php

namespace App\Services\Csp\Policies;

use Spatie\Csp\Directive;
use Spatie\Csp\Keyword;
use Spatie\Csp\Policy;
use Spatie\Csp\Preset;
use Spatie\Csp\Scheme;
use Spatie\Csp\Value;

/**
 * The portal's Content-Security-Policy: everything from the portal itself,
 * plus what Stripe, PayPal, Google Fonts and the rich text editor (HugeRTE) need.
 */
class SonarCustomerPortalPolicy implements Preset
{
    public function configure(Policy $policy): void
    {
        $policy
            ->add(Directive::BASE, Keyword::SELF)
            ->add(Directive::CONNECT, [Keyword::SELF, 'api.stripe.com'])
            ->add(Directive::DEFAULT, Keyword::SELF)
            ->add(Directive::FORM_ACTION, [Keyword::SELF, 'www.paypal.com'])
            ->add(Directive::IMG, Keyword::SELF)
            ->add(Directive::MEDIA, Keyword::SELF)
            ->add(Directive::OBJECT, Keyword::NONE)
            // Inline scripts must carry the nonce of the request (@cspNonce in the views).
            ->add(Directive::SCRIPT, Keyword::SELF)
            ->addNonce(Directive::SCRIPT)
            ->add(Directive::SCRIPT, 'js.stripe.com')
            // No nonce for styles: a nonce would switch 'unsafe-inline' off, and HugeRTE
            // (a fork of TinyMCE 6) needs it. See https://www.tiny.cloud/docs/tinymce/6/tinymce-and-csp/
            ->add(Directive::STYLE, [
                Keyword::SELF,
                Scheme::DATA,
                'https://fonts.googleapis.com',
                'https://fonts.gstatic.com',
                Keyword::UNSAFE_INLINE,
            ])
            ->add(Directive::FONT, [
                Keyword::SELF,
                Scheme::DATA,
                'https://fonts.googleapis.com',
                'https://fonts.gstatic.com',
            ])
            ->add(Directive::FRAME, [Keyword::SELF, 'js.stripe.com'])
            ->add(Directive::FRAME_ANCESTORS, Keyword::NONE)
            ->add(Directive::UPGRADE_INSECURE_REQUESTS, Value::NO_VALUE);
    }
}
