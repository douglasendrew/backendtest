<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'currency' => ['sometimes', 'string', 'size:3', 'in:BRL,USD,EUR'],
            'method' => ['required', 'string', 'in:pix,credit_card,debit_card,boleto'],
            'reference' => ['sometimes', 'string', 'max:120', 'unique:payments,reference'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'customer_email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'simulated_status' => ['sometimes', 'string', 'in:pending,approved,declined,failed'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'O valor do pagamento (amount) é obrigatório.',
            'amount.gt' => 'O valor do pagamento deve ser maior que zero.',
            'method.required' => 'O método de pagamento (method) é obrigatório.',
            'method.in' => 'Método inválido. Valores aceitos: pix, credit_card, debit_card, boleto.',
            'reference.unique' => 'Já existe um pagamento cadastrado com esta referência.',
            'simulated_status.in' => 'Status simulado inválido. Valores aceitos: pending, approved, declined, failed.',
        ];
    }
}
