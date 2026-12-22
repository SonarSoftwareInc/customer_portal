@extends('layouts.full')
@section('content')
<div class="container-fluid">
<br>
<div class="card">
<div class="card-body">
   <div class="mb-3">
      <div class="row">
         <div class="col ml-n2">
            <h4 class="card-title mb-1">
               {{$ticket->getSubject()}}
            </h4>
            <hr>
            @if(count($replies) > 0)
            @foreach($replies as $reply)
            <div class="row">
               <div class="col ml-n2">
                  @if($reply->incoming == true)
                  <div class="comment-right mb-4">
                     <div class="comment-body-sent">
                        <div class="row">
                           <div class="col">
                              <h5 class="comment-title">
                                 {{utrans("tickets.youWrote")}}
                              </h5>
                           </div>
                           <div class="col-auto">
                              <time class="comment-time-light">
                              {{Formatter::datetime($reply->created_at, true)}} <i class="fe fe-clock ml-1"></i>
                              </time>
                           </div>
                        </div>
                        @else
                        <div class="comment-left mb-4">
                           <div class="comment-body">
                              <div class="row">
                                 <div class="col">
                                    <h5 class="comment-title">
                                       {{utrans("tickets.ispWrote",['companyName' => config("customer_portal.company_name")])}}
                                    </h5>
                                 </div>
                                 <div class="col-auto">
                                    <time class="comment-time-dark">
                                    {{Formatter::datetime($reply->created_at, true)}} <i class="fe fe-clock ml-1"></i>
                                    </time>
                                 </div>
                              </div>
                              @endif
                              <div class="comment-text">
                                 {!! sanitize_html($reply->text) !!}
                              </div>
                           </div>
                        </div>
                     </div>
                  </div>
                  @endforeach
                  @endif
               </div>
            </div>
         </div>
      </div>
   </div>
   <div class="card">
      <div class="card-body">
         {{ html()->form('POST', action('\App\Http\Controllers\TicketController@postReply', ['tickets' => $ticket->getTicketID()]))->attributes(['id' => 'replyForm'])->open() }}
         <div class="form-group">
            {{ html()->textarea("reply")->attributes(['class' => 'form-control', 'id' => 'reply', 'placeholder' => utrans("tickets.postAReplyPlaceholder"), 'cols' => 50, 'rows' => 10]) }}
         </div>
         <button type="submit" id="submitButton" class="btn btn-outline-primary">{{utrans("actions.postReply")}}</button>
         {{ html()->form()->close() }}
      </div>
   </div>
</div>
@endsection
@section('additionalJS')
<script type="text/javascript" src="/assets/js/pages/tickets/show.js"></script>
<script type="text/javascript" src="/assets/libs/js-validation/jsvalidation.min.js"></script>
{!! JsValidator::formRequest('App\Http\Requests\TicketReplyRequest','#replyForm') !!}
@endsection
