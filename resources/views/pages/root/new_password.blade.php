@extends('layouts.root')
@section('content')
<body class="page-login">
   <div class="wrapper">
      <section id="main" class="section content animated fadeInDown delayed_02s">
         <a>
         <img class="logo-form" src="/assets/img/logo.png">
         </a>
         <h1 class="fake-half">{{trans("headers.newPassword",[],$language)}}</h1>
         <p>{{trans("register.resetDescription",[],$language)}}</p>
         {{ html()->form('POST', action('\App\Http\Controllers\AuthenticationController@updateContactWithNewPassword', ['token' => $passwordReset->token]))->attributes(['id' => 'passwordResetForm'])->open() }}
         <div class="label label-text">
            <label for="input-email">{{trans("register.email",[],$language)}}</label>
            {{ html()->email("email")->attributes(['id' => 'email', 'placeholder' => trans("register.email",[],$language)]) }}
         </div>
         <div class="label label-text">
            <label for="input-password">{{trans("register.password",[],$language)}}</label>
            {{ html()->password("password")->attributes(['id' => 'password', 'placeholder' => trans("register.password",[],$language)]) }}
         </div>
         <div class="label label-text">
            <label for="input-password">{{trans("register.confirmPassword",[],$language)}}</label>
            {{ html()->password("password_confirmation")->attributes(['id' => 'password_confirmation', 'placeholder' => trans("register.confirmPassword",[],$language)]) }}
         </div>
         <div class="half vcenter label">
            <div><button type="submit" value="{{trans("actions.resetPassword",[],$language)}}">{{trans("actions.resetPassword",[],$language)}}</button></div>
         </div>
         <small><a href="{{action([\App\Http\Controllers\AuthenticationController::class, 'index'])}}">{{trans("register.back",[],$language)}}</a></small>
         {{ html()->form()->close() }}
      </section>
   </div>
</body>
@endsection
@section('additionalJS')
<script type="text/javascript" src="/assets/libs/js-validation/jsvalidation.min.js"></script>
{!! JsValidator::formRequest('App\Http\Requests\PasswordUpdateRequest','#passwordResetForm') !!}
@endsection
