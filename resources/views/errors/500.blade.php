@extends('layouts.no_nav')
@php
    // Show the page in the customer's language, as utrans() does elsewhere. The lookup can read
    // the database, which may be what failed. In that case use the language remembered in the
    // customer's cookie if there is one, and English otherwise.
    try {
        $errorLanguage = app(\App\Services\LanguageService::class)->getUserLanguage(request());
    } catch (\Throwable $e) {
        $cookieLanguage = request()->cookie('language');
        $errorLanguage = is_string($cookieLanguage) && array_key_exists($cookieLanguage, getAvailableLanguages())
            ? $cookieLanguage
            : 'en';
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
                            {{trans("errors.apiPermissionsFailure", [], $errorLanguage)}}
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
