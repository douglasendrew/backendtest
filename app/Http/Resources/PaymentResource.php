<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gateway_id' => $this->gateway_id,
            'reference' => $this->reference,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'method' => $this->method,
            'status' => $this->status,
            'description' => $this->description,
            'customer' => [
                'name' => $this->customer_name,
                'email' => $this->customer_email,
            ],
            'pix_code' => $this->pix_code,
            'environment' => $this->environment,
            'simulated' => (bool) $this->simulated,
            'metadata' => $this->metadata,
            'error' => $this->error_code ? [
                'code' => $this->error_code,
                'message' => $this->error_message,
            ] : null,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
