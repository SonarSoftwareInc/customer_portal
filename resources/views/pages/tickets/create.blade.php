@extends('layouts.full')
@section('content')
<div class="container-fluid">
   <div class="row justify-content-center">
      <div class="col-12">
         <div class="header mt-md-5">
            <div class="header-body">
               <div class="row align-items-center">
                  <div class="col">
                     <h6 class="header-pretitle">
                        {{utrans("tickets.createNewTicket")}}
                     </h6>
                     <h1 class="header-title">
                      {{utrans("headers.tickets")}}
                     </h1>
                  </div>
                  <div class="col-auto">
                  </div>
               </div>
               <div class="row align-items-center">
                  <div class="col">
                  </div>
               </div>
            </div>
         </div>
         <div class="card">
            <div class="card-body">
               {{ html()->form('POST', action('\App\Http\Controllers\TicketController@store'))->attributes(['id' => 'ticketForm'])->open() }}
               <div class="form-group">
                  <label for="subject">{{utrans("tickets.subject")}}</label>
                  <div class="input-group input-group-merge">
                     {{ html()->text("subject")->attributes(['class' => 'form-control form-control-prepended', 'id' => 'subject', 'placeholder' => utrans("tickets.subjectLong")]) }}
                     <div class="input-group-prepend">
                        <div class="input-group-text">
                           <span class="fe fe-message-square"></span>
                        </div>
                     </div>
                  </div>
               </div>
               <div class="form-group">
                  <label for="description">{{utrans("tickets.description")}}</label>
                  {{ html()->textarea("description")->attributes(['class' => 'form-control', 'id' => 'description', 'placeholder' => utrans("tickets.descriptionLong"), 'cols' => 50, 'rows' => 10]) }}
               </div>
               <button type="submit" id="submitButton" class="btn btn-outline-primary">{{utrans("actions.createTicket")}}</button>
               {{ html()->form()->close() }}
            </div>
         </div>
      </div>
   </div>
</div>
</div>
</div>
@endsection
@section('additionalJS')
<script type="text/javascript" src="/assets/js/pages/tickets/create.js"></script>
<script type="text/javascript" src="/assets/libs/js-validation/jsvalidation.min.js"></script>
{!! JsValidator::formRequest('App\Http\Requests\TicketRequest','#ticketForm') !!}
@endsection