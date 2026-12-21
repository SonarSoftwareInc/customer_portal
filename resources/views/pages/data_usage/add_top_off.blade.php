@extends('layouts.full')
@section('content')
<div class="main-content">
<div class="container-fluid">
   <div class="row justify-content-center">
      <div class="col-12">
         <div class="header mt-md-5">
            <div class="header-body">
               <div class="row align-items-center">
                  <div class="col">
                     <h6 class="header-pretitle">
                     </h6>
                     <h1 class="header-title">
                        {{utrans("headers.purchaseAdditionalData")}}
                     </h1>
                  </div>
                  <div class="col-auto">
                  </div>
               </div>
            </div>
         </div>
         {{ html()->form('POST', action('\App\Http\Controllers\DataUsageController@addTopOff'))->attributes(['id' => 'topOffForm', 'autocomplete' => 'on'])->open() }}
	<h6 class="header-pretitle mb-4">
            <i class="fe fe-zap"></i> {{utrans("data_usage.quantity")}}
        </h6>
         <div class="card">
            <div class="card-header">
               <div class="row align-items-center">
                  <div class="col">
                     <h4 class="card-header-title">
                        <input type="range" min="1" max="20" step="1" value="1" id="quantity" class="custom-range" name="quantity">
                     </h4>
                  </div>
                  <div class="col-auto">
                     <a href="#" class="btn btn-sm btn-white" id="addQuantity">
                     +
                     </a>
                  </div>
               </div>
            </div>
            <div class="card-header">
               <div class="row align-items-center">
                  <div class="col">
                     <div class="card-body">
                        <span id="calculatedAmount">{{utrans("data_usage.topOffTotal",['count' => $policyDetails->overage_units_in_gigabytes, 'cost' => \App\Facades\Formatter::currency($policyDetails->overage_cost)])}}</span> <i class="fe fe-check-circle text-success"></i>
                     </div>
                  </div>
                  <div class="col-auto">
                     <button type="submit" class="btn btn-primary mb-3">
                     {{utrans("data_usage.confirmTopOffAddition")}}
                     </button>
                  </div>
                  <input type="hidden" id="cost" value="{{$policyDetails->overage_cost}}">
                  <input type="hidden" id="units" value="{{$policyDetails->overage_units_in_gigabytes}}">
                  {{ html()->form()->close() }}
               </div>
            </div>
         </div>
      </div>
   </div>
</div>
@endsection
@section('additionalJS')
<script nonce="{{ csp_nonce() }}">
   var units = $("#units").val();
   var cost = $("#cost").val();

   function addValue() {
       var quantity = document.getElementById('quantity');
       // The slider keeps the value within its own limits.
       quantity.value = parseInt(quantity.value, 10) + 1;
       updateCalcValue(quantity.value);
   }

   function updateCalcValue(value) {
       $("#calculatedAmount").html(Lang.get("data_usage.topOffTotal", {
           count: value * units,
           cost: (cost * value).formatCurrency(_portal.currencySymbol)
       }));
   }

   // Wired up here rather than with onchange/onclick attributes, which the Content Security Policy blocks.
   $("#quantity").on("input change", function () {
       updateCalcValue(this.value);
   });
   $("#addQuantity").on("click", function (event) {
       event.preventDefault();
       addValue();
   });
</script>
@endsection
