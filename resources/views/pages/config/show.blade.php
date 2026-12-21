@extends('layouts.no_nav')
@section('content')
<div class="container-fluid">
   <div class="row justify-content-center">
      <div class="col-lg-8 col-md-8 col-12">
          <div class="header mt-md-5">
            <div class="header-body">
               <div class="row align-items-center">
                 <div class="col">
                   <h1 class="header-title">
                     App Configuration
                   </h1>
                 </div>
                 <div class="col-auto">
                   <a href="{{ url('/') }}" class="btn btn-sm btn-primary">
                     Back to Dashboard
                   </a>
                 </div>
               </div>
            </div>
          </div>
         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-settings mr-3"></i> System Settings
               </h4>
            </div>
            <div class="card-body">
               {{ html()->form('POST', url()->current())->attributes(['id' => 'configForm', 'class' => 'mb-4', 'autocomplete' => 'on'])->acceptsFiles()->open() }}
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Application URL
                        </label>
                        {{ html()->text("url", $systemSetting->url)->attributes(['id' => 'url', 'class' => 'form-control', 'placeholder' => "https://myisp.org", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'Set the URL of your customer portal (eg. https://myisp.org)']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1 mb--5">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Locale
                        </label>
                        {{ html()->select('locale', getAvailableLanguages(), $systemSetting->locale)->attributes(['id' => 'locale', 'class' => 'form-control', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'The default two-letter language identifier to be used by your customer portal, eg. en']) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-cast mr-3"></i> Design Settings
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Logo
                        </label> <br>
                        {{-- html() gives a field an id equal to its name. These had no id before and are kept without one. --}}
                        {{ html()->file('image')->class('form-control')->forgetAttribute('id') }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Branding Cover
                        </label> <br>
                        {{ html()->file('cover')->class('form-control')->forgetAttribute('id') }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           FCC Label Zip File (<a href="https://fcclabel.sonar.software">fcclabel.sonar.software</a>)
                        </label> <br>
                        {{ html()->file('fcclabels')->class('form-control')->forgetAttribute('id') }}
                     </div>
                  </div>
               </div>
               {{--<div class="row mt-1">--}}
               {{--<div class="col-12 mb--3 ">--}}
               {{--<div class="form-group">--}}
               {{--<label>--}}
               {{--Primary Color--}}
               {{--</label>--}}
               {{--</div>--}}
               {{--</div>--}}
               {{--</div>--}}
               {{--<div class="row">--}}
               {{--<div class="col-3">--}}
               {{--<input id="primaryColor" type="text" class="form-control" value="pink" />--}}
               {{--</div>--}}
               {{--</div>--}}
            </div>
         </div>


         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-mail mr-3"></i> Mail Settings
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Mail Host
                        </label>
                        {{ html()->text("mail_host", $systemSetting->mail_host)->attributes(['id' => 'mail_host', 'class' => 'form-control', 'placeholder' => "mailtrap.io", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'The hostname for your mail server']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Mail Port
                        </label>
                        <div class="input-group input-group-merge mb-3">
                           {{ html()->text("mail_port", $systemSetting->mail_port)->attributes(['id' => 'mail_port', 'class' => 'form-control form-control-prepended', 'placeholder' => "2525", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'The port that your mail server is listening on']) }}
                        </div>
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Mail Username
                        </label>
                        {{ html()->text("mail_username", $systemSetting->mail_username)->attributes(['id' => 'mail_username', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'The administrative username for your mail server']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-8 ">
                     <div class="form-group">
                        <label>
                           Mail Password
                        </label>
                        {{ html()->text("mail_password", $systemSetting->mail_password)->attributes(['id' => 'mail_password', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'The administrative password for your mail server']) }}
                     </div>
                  </div>
                  <div class="col-auto ">
                     <div class="form-group">
                        <label>
                           Reveal
                        </label>
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input id="passwd-reveal" class="custom-control-input" data-toggle="tooltip" data-trigger="hover" data-placement="left" data-offset="3" name="passwd-reveal" type="checkbox" value="1">
                           <label class="custom-control-label" for="passwd-reveal"></label>
                        </div>
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           {{-- What an unticked box sends. Plain HTML on purpose: html()->hidden() would refill it from the last submit, and a ticked box could then not be unticked after a failed save. --}}
                           <input type="hidden" name="mail_encryption" value="0">
                           {{ html()->checkbox("mail_encryption", $systemSetting->mail_encryption)->attributes(['id' => 'mail_encryption', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'If your mail server utilizes TLS encryption, then leave this enabled']) }}
                           <label class="custom-control-label" for="mail_encryption"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Encryption (TLS)
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Sender Email
                        </label>
                        {{ html()->email("mail_from_address", $systemSetting->mail_from_address)->attributes(['id' => 'mail_from_address', 'class' => 'form-control', 'placeholder' => "donotreply@ispportal.net", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'The email address that your customers will recieve automated messages from']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Sender Name
                        </label>
                        {{ html()->text("mail_from_name", $systemSetting->mail_from_name)->attributes(['id' => 'mail_from_name', 'class' => 'form-control', 'placeholder' => "ISP", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'The name that will show up on the Sender Email address']) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-settings mr-3"></i> General Config
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           ISP Name
                        </label>
                        {{ html()->text("isp_name", $systemSetting->isp_name)->attributes(['id' => 'isp_name', 'class' => 'form-control', 'placeholder' => "islandNet", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-original-title' => 'Your company name, to be used throughout the customer portal']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Decimal Separator
                        </label>
                        {{ html()->text("decimal_separator", $systemSetting->decimal_separator)->attributes(['id' => 'decimal_separator', 'class' => 'form-control', 'placeholder' => ".", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'The symbol to be used as a decimal, eg $34<strong>.</strong>95']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Thousands Separator
                        </label>
                        <div class="input-group mb-3">
                           {{ html()->text("thousands_separator", $systemSetting->thousands_separator)->attributes(['id' => 'thousands_separator', 'class' => 'form-control', 'placeholder' => ",", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'The symbol to be used as a comma, eg $3<strong>,</strong>953']) }}
                        </div>
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Currency Symbol
                        </label>
                        {{ html()->text("currency_symbol", $systemSetting->currency_symbol)->attributes(['id' => 'currency_symbol', 'class' => 'form-control', 'placeholder' => "$", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'The symbol used to show currency, eg <strong>$</strong>100']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Country
                        </label>
                        {{ html()->select("country", countries(), $systemSetting->country)->attributes(['id' => 'country', 'class' => 'form-control', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Your valid, two-letter country code (eg. US)'])->placeholder("US") }}
                     </div>
                  </div>
               </div>
               @if(count(subdivisions(config("customer_portal.country"))) != 0)
               <div id="stateWrapper" class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           State
                        </label>
                        {{ html()->select("state", subdivisions(config("customer_portal.country")), config("customer_portal.state"))->attributes(['id' => 'state', 'class' => 'form-control state-control']) }}
                     </div>
                  </div>
               </div>
               @endif

               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="data_usage_enabled" value="0">
                           {{ html()->checkbox("data_usage_enabled", $systemSetting->data_usage_enabled)->attributes(['id' => 'data_usage_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Enable this to utilize data usage functionality']) }}
                           <label class="custom-control-label" for="data_usage_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable Data Usage
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="contracts_enabled" value="0">
                           {{ html()->checkbox("contracts_enabled", $systemSetting->contracts_enabled)->attributes(['id' => 'contracts_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Enable this to utilize contract functionality']) }}
                           <label class="custom-control-label" for="contracts_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable Agreements
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Required Password Strength
                        </label>
                        {{-- These options are 1-5 instead of 0-4, avoiding a migration and handling the offset in PasswordPolicy->isPasswordValid() --}}
                        {{ html()->select('password_strength_required', [
                            '1' => 'Risky Password (0)',
                            '2' => 'Very Guessable (1)',
                            '3' => 'Somewhat Guessable (2)',
                            '4' => 'Safely Unguessable (3)',
                            '5' => 'Very Unguessable (4)',
                        ], $systemSetting->password_strength_required)->attributes([
                            'id' => 'password_strength_required',
                            'class' => 'form-control',
                            'data-toggle' => 'tooltip',
                            'data-trigger' => 'hover',
                            'data-placement' => 'left',
                            'data-offset' => '3',
                            'data-html' => 'true',
                            'data-original-title' => 'The password strength standard required for new users and password resets',
                        ]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12 ">
                     <div class="form-group">
                        <label>
                           Login Page Message
                        </label>
                        {{ html()->textarea("login_page_message", $systemSetting->login_page_message)->attributes(['id' => 'login_page_message', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'The message shown to customers on the login page', 'cols' => 50, 'rows' => 10]) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-settings mr-3"></i> General Billing
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="show_detailed_transactions" value="0">
                           {{ html()->checkbox("show_detailed_transactions", $systemSetting->show_detailed_transactions)->attributes(['id' => 'show_detailed_transactions', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Show detailed transaction information to your users']) }}
                           <label class="custom-control-label" for="show_detailed_transactions"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Show Detailed Transactions
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="credit_card_payments_enabled" value="0">
                           {{ html()->checkbox("credit_card_payments_enabled", $systemSetting->credit_card_payments_enabled)->attributes(['id' => 'credit_card_payments_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Enable credit card payment functionality']) }}
                           <label class="custom-control-label" for="credit_card_payments_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable Credit Card Payments
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="bank_payments_enabled" value="0">
                           {{ html()->checkbox("bank_payments_enabled", $systemSetting->bank_payments_enabled)->attributes(['id' => 'bank_payments_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Enable bank payment functionality']) }}
                           <label class="custom-control-label" for="bank_payments_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable Bank Payments
                     </label>
                  </div>
               </div>
            </div>
         </div>

         <!-- Stripe -->
         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-credit-card mr-3"></i> Stripe Integration
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="stripe_enabled" value="0">
                           {{ html()->checkbox("stripe_enabled", $systemSetting->stripe_enabled)->attributes(['id' => 'stripe_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Integrate Stripe into your billing flow']) }}
                           <label class="custom-control-label" for="stripe_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable Stripe*
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Public API Token
                        </label>
                        {{ html()->text("stripe_public_api_key", $systemSetting->stripe_public_api_key)->attributes(['id' => 'stripe_public_api_key', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Your public API token provided by Stripe']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Private API Token
                        </label>
                        {{ html()->text("stripe_private_api_key", $systemSetting->stripe_private_api_key)->attributes(['id' => 'stripe_private_api_key', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Your private API token provided by Stripe']) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>

         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-credit-card mr-3"></i> GoCardless Integration
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="go_cardless_enabled" value="0">
                           {{ html()->checkbox("go_cardless_enabled", $systemSetting->go_cardless_enabled)->attributes(['id' => 'go_cardless_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Integrate GoCardless into your billing flow']) }}
                           <label class="custom-control-label" for="go_cardless_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable GoCardless
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           API Token
                        </label>
                        {{ html()->text("go_cardless_access_token", $systemSetting->go_cardless_access_token)->attributes(['id' => 'go_cardless_access_token', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Your merchant API token provided by GoCardless']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Currency Mode
                        </label>
                        {{ html()->select('go_cardless_currency_code', array('AUD' => 'AUD', 'CAD' => 'CAD', 'DKK' => 'DKK', 'EUR' => 'EUR', 'GBP' => 'GBP', 'NZD' => 'NZD', 'SEK' => 'SEK', 'USD' => 'USD', 'XCD' => 'XCD'), $systemSetting->go_cardless_currency_code)->attributes(['id' => 'go_cardless_currency_code', 'class' => 'form-control', 'data-toggle' => 'select']) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-credit-card mr-3"></i> PayPal Integration
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="paypal_enabled" value="0">
                           {{ html()->checkbox("paypal_enabled", $systemSetting->paypal_enabled)->attributes(['id' => 'paypal_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Enable or disable PayPal integration in your payment flow']) }}
                           <label class="custom-control-label" for="paypal_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable PayPal
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           API Client ID
                        </label>
                        {{ html()->text("paypal_api_client", $systemSetting->paypal_api_client)->attributes(['id' => 'paypal_api_client', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Your merchant API ID provided by PayPal']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           API Client Secret
                        </label>
                        {{ html()->text("paypal_api_client_secret", $systemSetting->paypal_api_client_secret)->attributes(['id' => 'paypal_api_client_secret', 'class' => 'form-control', 'placeholder' => "", 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Your merchant API secret provided by PayPal']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           PayPal Currency
                        </label>
                        {{ html()->select('paypal_currency_code', $paypalCurrency, $systemSetting->paypal_currency_code)->attributes([
                            'id' => 'paypal_currency_code',
                            'class' => 'form-control',
                            'data-toggle' => 'tooltip',
                            'data-trigger' => 'hover',
                            'data-placement' => 'left',
                            'data-offset' => '3',
                            'data-html' => 'true',
                            'data-original-title' => 'The currency mode your PayPal account is configured for',
                        ]) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-message-circle mr-3"></i> Tickets
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="form-group">
                     <div class="col-auto ">
                        <!-- Toggle -->
                        <div class="custom-control custom-checkbox-toggle mt-1">
                           <input type="hidden" name="ticketing_enabled" value="0">
                           {{ html()->checkbox("ticketing_enabled", $systemSetting->ticketing_enabled)->attributes(['id' => 'ticketing_enabled', 'class' => 'custom-control-input', 'data-toggle' => 'tooltip', 'data-trigger' => 'hover', 'data-placement' => 'left', 'data-offset' => '3', 'data-html' => 'true', 'data-original-title' => 'Enable tickets in your customer portal']) }}
                           <label class="custom-control-label" for="ticketing_enabled"></label>
                        </div>
                     </div>
                  </div>
                  <div class="col-auto mt-2">
                     <label>
                        Enable Ticketing
                     </label>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Inbound Email
                        </label>
                        {{ html()->select("inbound_email_account_id", $inboundEmailAccounts, $systemSetting->inbound_email_account_id)->attributes(['id' => 'inbound_email_account_id', 'class' => 'form-control']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Ticket Group
                        </label>
                        {{ html()->select("ticket_group_id", $ticketGroups, $systemSetting->ticket_group_id)->attributes(['id' => 'ticket_group_id', 'class' => 'form-control']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Ticket Priority
                        </label>
                        {{ html()->select("ticket_priority", [1 => 'Critical', 2 => 'High', 3 => 'Medium', 4 => 'Low'], $systemSetting->ticket_priority)->attributes(['id' => 'ticket_priority', 'class' => 'form-control']) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>

         <div class="card">
            <div class="card-header">
               <h4 class="card-header-title text-muted">
                  <i class="fe fe-info mr-3"></i> Additional Payment Information
               </h4>
            </div>
            <div class="card-body">
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Customer Service Phone Number
                        </label>
                        {{ html()->text("customer_service_contact_phone", $systemSetting->customer_service_contact_phone)->attributes(['id' => 'customer_service_contact_phone', 'class' => 'form-control', 'placeholder' => "555-555-5555"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Customer Service Email Address
                        </label>
                        {{ html()->email("customer_service_contact_email", $systemSetting->customer_service_contact_email)->attributes(['id' => 'customer_service_contact_email', 'class' => 'form-control', 'placeholder' => "test@example.com"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Company Address
                        </label>
                        {{ html()->text("company_address", $systemSetting->company_address)->attributes(['id' => 'company_address', 'class' => 'form-control', 'placeholder' => "Company Address"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Transaction Currency
                        </label>
                        <!-- Form select with system settings currency  -->
                        {{ html()->select("transaction_currency", $currencies, $systemSetting->transaction_currency)->attributes(['id' => 'transaction_currency', 'class' => 'form-control']) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Return & Refund Policy Link
                        </label>
                        {{ html()->text("return_refund_policy_link", $systemSetting->return_refund_policy_link)->attributes(['id' => 'return_refund_policy_link', 'class' => 'form-control', 'placeholder' => "https://example.com/return-refund-policy"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Privacy Policy Link
                        </label>
                        {{ html()->text("privacy_policy_link", $systemSetting->privacy_policy_link)->attributes(['id' => 'privacy_policy_link', 'class' => 'form-control', 'placeholder' => "https://example.com/privacy-policy"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Delivery Policy Link
                        </label>
                        {{ html()->text("delivery_policy_link", $systemSetting->delivery_policy_link)->attributes(['id' => 'delivery_policy_link', 'class' => 'form-control', 'placeholder' => "https://example.com/delivery-policy"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Consumer Data Privacy Policy Link
                        </label>
                        {{ html()->text("consumer_data_privacy_policy_link", $systemSetting->consumer_data_privacy_policy_link)->attributes(['id' => 'consumer_data_privacy_policy_link', 'class' => 'form-control', 'placeholder' => "https://example.com/consumer-data-privacy-policy"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Secure Checkout Policy Link
                        </label>
                        {{ html()->text("secure_checkout_policy_link", $systemSetting->secure_checkout_policy_link)->attributes(['id' => 'secure_checkout_policy_link', 'class' => 'form-control', 'placeholder' => "https://example.com/secure-checkout-policy"]) }}
                     </div>
                  </div>
               </div>
               <div class="row mt-1">
                  <div class="col-12">
                     <div class="form-group">
                        <label>
                           Terms and Conditions Link
                        </label>
                        {{ html()->text("terms_and_conditions_link", $systemSetting->terms_and_conditions_link)->attributes(['id' => 'terms_and_conditions_link', 'class' => 'form-control', 'placeholder' => "https://example.com/terms-and-conditions"]) }}
                     </div>
                  </div>
               </div>
            </div>
         </div>
         <div class="row mt-1 mb-4">
            <div class="col-12">
               <button type="submit" class="btn btn-primary">
                  Save Changes
               </button>
               {{ html()->form()->close() }}
            </div>
         </div>
      </div>
   </div>
</div>
@endsection
@section('additionalJS')
<script src="/assets/libs/jquery-payment-plugin/jquery.payment.min.js"></script>
<script src="/assets/libs/bootstrap-colorpicker-plugin/bootstrap-colorpicker.min.js"></script>
<script src="/assets/js/pages/settings/settings.js"></script>
<script src="/assets/libs/tinymce/tinymce.min.js"></script>
<script src="/assets/libs/tinymce/jquery.tinymce.min.js"></script>

<script nonce="{{ csp_nonce() }}">
   $(function() {
      $('[data-toggle="tooltip"]').tooltip()
   })
   $(function() {

      $('textarea#login_page_message').tinymce({
         height: 300,
         menubar: false,
         plugins: [
            'advlist autolink lists link anchor',
            'searchreplace visualblocks code paste'
         ],
         toolbar: 'undo redo | formatselect | bold italic underline link | alignleft aligncenter alignright alignjustify | bullist numlist | removeformat'
      });

      $('#primaryColor').colorpicker({
         customClass: 'colorpicker-2x',
         sliders: {
            saturation: {
               maxLeft: 200,
               maxTop: 200
            },
            hue: {
               maxTop: 200
            },
            alpha: {
               maxTop: 200
            }
         }
      });
   });
</script>
@endsection