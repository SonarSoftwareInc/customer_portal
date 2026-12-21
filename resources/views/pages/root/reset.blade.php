@extends('layouts.root')
@section('content')
<body class="page-login">
   <div class="wrapper">
      <section id="main" class="section content animated fadeInDown delayed_02s">
         <a>
         <img class="logo-form" src="/assets/img/logo.png">
         </a>
         <h1 class="fake-half">{{trans("headers.forgotUsernameOrPassword",[],$language)}}</h1>
         <p>{{trans("register.forgotDescription",[],$language)}}</p>
         {{ html()->form('POST', action('\App\Http\Controllers\AuthenticationController@sendResetEmail'))->attributes(['id' => 'passwordResetForm'])->open() }}
         <div class="label label-text">
            <label for="input-email">{{trans("register.email",[],$language)}}</label>
            {{ html()->email("email")->attributes(['id' => 'email', 'placeholder' => trans("register.email",[],$language)]) }}
         </div>
         <div class="half vcenter label">
            <div><button type="submit" value="{{trans("actions.sendResetEmail",[],$language)}}">{{trans("actions.sendResetEmail",[],$language)}}</button></div>
         </div>
         <small><a href="{{action([\App\Http\Controllers\AuthenticationController::class, 'index'])}}">{{trans("register.back",[],$language)}}</a></small>
         {{ html()->form()->close() }}
      </section>
   </div>
</body>
<script nonce="{{ csp_nonce() }}">
window.onbeforeunload = function(e){
    document.getElementById('main').className = 'section content animated fadeOutUp';
}
</script>
@endsection
@section('additionalJS')
<script type="text/javascript" src="/assets/libs/js-validation/jsvalidation.min.js"></script>
{!! JsValidator::formRequest('App\Http\Requests\SendPasswordResetRequest','#passwordResetForm') !!}
@endsection
