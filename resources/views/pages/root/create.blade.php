@extends('layouts.root')
@section('content')
<body class="page-login">
   <div class="wrapper">
      <section id="main" class="section content animated fadeInDown delayed_02s">
         <a>
         <img class="logo-form" src="/assets/img/logo.png">
         </a>
         <h1 class="fake-half">{{trans("headers.createYourAccount",[],$language)}}</h1>
         <p>{{trans("register.creationDescription",[],$language)}}</p>
         {{ html()->form('POST', action('\App\Http\Controllers\AuthenticationController@createAccount', ['token' => $creationToken->token]))->attributes(['id' => 'createForm'])->open() }}
         <div class="label label-text">
            <label for="email">{{trans("register.email",[],$language)}}</label>
            {{ html()->email("email")->attributes(['id' => 'email', 'placeholder' => trans("register.email",[],$language)]) }}
         </div>
         <div class="label label-text">
            <label for="username">{{trans("register.username",[],$language)}}</label>
            {{ html()->text("username")->attributes(['id' => 'username', 'placeholder' => trans("register.username",[],$language)]) }}
         </div>
         <div class="label label-text">
            <label for="password">{{trans("register.password",[],$language)}}</label>
            {{ html()->password("password")->attributes(['id' => 'password', 'placeholder' => trans("register.password",[],$language)]) }}
         </div>
         <div class="label label-text">
            <label for="password_confirmation">{{trans("register.confirmPassword",[],$language)}}</label>
            {{ html()->password("password_confirmation")->attributes(['id' => 'password_confirmation', 'placeholder' => trans("register.confirmPassword",[],$language)]) }}
         </div>
         <div class="half vcenter label">
            <div><button type="submit" value="{{trans("actions.createAccount",[],$language)}}">{{trans("actions.createAccount",[],$language)}}</button></div>
         </div>
         {{ html()->form()->close() }}
         <small><a href="{{action([\App\Http\Controllers\AuthenticationController::class, 'index'])}}">{{trans("register.back",[],$language)}}</a></small>
      </section>
   </div>
</body>
@endsection
@section('additionalJS')
<script nonce="{{ csp_nonce() }}">
window.onbeforeunload = function(e){
    document.getElementById('main').className = 'section content animated fadeOutUp';
}
</script>
<script type="text/javascript" src="/assets/libs/js-validation/jsvalidation.min.js"></script>
{!! JsValidator::formRequest('App\Http\Requests\AccountCreationRequest','#createForm') !!}
@endsection
