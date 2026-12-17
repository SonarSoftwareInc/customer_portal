<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Request;

class CreditCardPaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        //The card fields are still posted, hidden, when the customer pays with something other than a new card
        $payingWithNewCard = in_array($this->input('payment_method'), [null, 'new_card'], true);

        return [
            'cc-number' => 'required_if:payment_method,new_card', //this can contain spaces
            'name' => 'required_if:payment_method,new_card',
            'expirationDate' => 'required_if:payment_method,new_card', //this has the / separator in it
            'makeAuto' => 'boolean',
            'amount' => 'required|numeric|min:0.01',
            'country' => 'required_if:payment_method,new_card',
            'line1' => 'required_if:payment_method,new_card',
            'city' => 'required_if:payment_method,new_card',
            'state' => 'required_if:payment_method,new_card',
            'zip' => 'required_if:payment_method,new_card',
            'cvc' => 'required_if:payment_method,new_card'.($payingWithNewCard ? '|nullable|digits_between:3,4' : ''),
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function messages(): array
    {
        return [
            'cvc.numeric' => utrans('errors.invalidSecurityCode'),
            'cvc.digits_between' => utrans('errors.invalidSecurityCode'),
        ];
    }
}
