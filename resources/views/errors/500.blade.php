@extends('layouts.no_nav')
@php
    // Show the page in the customer's language: their saved language, else their language cookie,
    // else the portal's language. Looking up the saved language reads the database, which may be
    // what failed. In that case use the cookie if the portal offers that language, and the
    // portal's language otherwise.
    try {
        $errorLanguage = app(\App\Services\LanguageService::class)->getUserLanguage(request());
    } catch (\Throwable) {
        $cookieLanguage = request()->cookie('language');
        $errorLanguage = \App\Services\LanguageService::isAvailable($cookieLanguage)
            ? $cookieLanguage
            : \Illuminate\Support\Facades\Lang::getLocale();
    }
@endphp
@section('content')
    <div class="container-fluid">
        <div class="row justify-content-center pt-6">
            <div class="col-lg-8 col-md-8 col-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="card-header-title text-muted">
                            <i class="fe fe-settings mr-3"></i> {{trans("errors.500error", [], $errorLanguage)}}
                        </h4>
                    </div>
                    <div class="card-body">
                        @if($exception->getMessage() == 'You are not authorized to perform that action')
                            {{-- Not escaped: the text is the portal's own and links to the readme. --}}
                            {!! trans("errors.apiPermissionsFailure", [], $errorLanguage) !!}
                        @elseif(session('outcome_unknown') && session('errors'))
                            {{-- A warning not to pay again, which "try again later" must not replace. --}}
                            {{session('errors')->first()}}
                        @else
                            {{trans("errors.unexpectedError", [], $errorLanguage)}}
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
@section('additionalJS')
@endsection
