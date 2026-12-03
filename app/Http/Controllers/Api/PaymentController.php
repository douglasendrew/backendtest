<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\GatewayException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\JuntosefazGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

class PaymentController extends Controller
{
    public function __construct(
        private readonly JuntosefazGatewayService $gateway
    ) {}

    #[OA\Get(
        path: '/api/payments',
        summary: 'Listar pagamentos',
        description: 'Retorna a lista paginada de pagamentos registrados, com suporte a filtros por status, método e referência.',
        tags: ['Payments'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'approved', 'declined', 'failed', 'refunded'])),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pix', 'credit_card', 'debit_card', 'boleto'])),
            new OA\Parameter(name: 'reference', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15, maximum: 100)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lista de pagamentos retornada com sucesso'),
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);

        $payments = Payment::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->string('method')))
            ->when($request->filled('reference'), fn ($q) => $q->where('reference', 'like', '%' . $request->string('reference') . '%'))
            ->latest()
            ->paginate($perPage);

        return PaymentResource::collection($payments);
    }

    #[OA\Post(
        path: '/api/payments',
        summary: 'Criar pagamento',
        description: 'Cria uma transação de pagamento, envia ao gateway Juntos Se Faz (Staging) e persiste o resultado no banco de dados.',
        tags: ['Payments'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['amount', 'method'],
                properties: [
                    new OA\Property(property: 'amount', type: 'number', format: 'float', example: 39.90),
                    new OA\Property(property: 'currency', type: 'string', example: 'BRL', enum: ['BRL', 'USD', 'EUR']),
                    new OA\Property(property: 'method', type: 'string', example: 'pix', enum: ['pix', 'credit_card', 'debit_card', 'boleto']),
                    new OA\Property(property: 'reference', type: 'string', example: 'pedido-1001'),
                    new OA\Property(property: 'description', type: 'string', example: 'E-book Laravel na Prática'),
                    new OA\Property(property: 'customer_name', type: 'string', example: 'Maria Silva'),
                    new OA\Property(property: 'customer_email', type: 'string', format: 'email', example: 'maria@example.com'),
                    new OA\Property(property: 'simulated_status', type: 'string', example: 'approved', enum: ['pending', 'approved', 'declined', 'failed']),
                    new OA\Property(property: 'metadata', type: 'object', example: ['order_id' => 1001]),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Pagamento criado com sucesso'),
            new OA\Response(response: 422, description: 'Dados de entrada inválidos'),
            new OA\Response(response: 429, description: 'Limite de requisições do gateway excedido'),
            new OA\Response(response: 502, description: 'Erro na comunicação com o gateway'),
            new OA\Response(response: 503, description: 'Gateway indisponível ou credencial não configurada'),
            new OA\Response(response: 504, description: 'Timeout ao conectar ao gateway'),
        ]
    )]
    public function store(StorePaymentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $reference = $data['reference'] ?? 'pay_' . Str::lower(Str::random(12));

        $payment = Payment::create([
            'reference' => $reference,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'BRL',
            'method' => $data['method'],
            'status' => Payment::STATUS_PENDING,
            'description' => $data['description'] ?? null,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_email' => $data['customer_email'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);

        $gatewayPayload = array_filter([
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'method' => $payment->method,
            'description' => $payment->description,
            'name' => $payment->customer_name,
            'email' => $payment->customer_email,
            'metadata' => $payment->metadata,
            'status' => $data['simulated_status'] ?? null,
        ], fn ($value) => $value !== null);

        try {
            $response = $this->gateway->createPayment($gatewayPayload);
        } catch (GatewayException $e) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'error_code' => $e->errorCode,
                'error_message' => $e->getMessage(),
                'gateway_response' => $e->details,
            ]);

            return response()->json([
                'message' => $e->getMessage(),
                'error' => $e->errorCode,
                'payment' => new PaymentResource($payment->fresh()),
            ], $e->statusCode);
        }

        $status = in_array($response['status'] ?? '', Payment::ALLOWED_STATUSES, true)
            ? $response['status']
            : Payment::STATUS_PENDING;

        $payment->update([
            'gateway_id' => $response['id'] ?? null,
            'status' => $status,
            'pix_code' => $response['pix_code'] ?? null,
            'environment' => $response['environment'] ?? 'staging',
            'simulated' => (bool) ($response['simulated'] ?? true),
            'gateway_response' => $response,
            'paid_at' => $status === Payment::STATUS_APPROVED ? now() : null,
        ]);

        return (new PaymentResource($payment->fresh()))
            ->response()
            ->setStatusCode(201);
    }

    #[OA\Get(
        path: '/api/payments/{id}',
        summary: 'Consultar pagamento',
        description: 'Retorna os detalhes de um pagamento específico pelo seu UUID.',
        tags: ['Payments'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Pagamento encontrado'),
            new OA\Response(response: 404, description: 'Pagamento não encontrado'),
        ]
    )]
    public function show(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment);
    }

    #[OA\Post(
        path: '/api/payments/{id}/refund',
        summary: 'Estornar pagamento',
        description: 'Solicita o estorno de um pagamento aprovado junto ao gateway Juntos Se Faz.',
        tags: ['Payments'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'reason', type: 'string', example: 'Solicitação do cliente'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Pagamento estornado com sucesso'),
            new OA\Response(response: 404, description: 'Pagamento não encontrado'),
            new OA\Response(response: 422, description: 'Pagamento não pode ser estornado no status atual'),
            new OA\Response(response: 502, description: 'Erro na comunicação com o gateway'),
        ]
    )]
    public function refund(Request $request, Payment $payment): JsonResponse|PaymentResource
    {
        if ($payment->status !== Payment::STATUS_APPROVED) {
            return response()->json([
                'message' => 'Apenas pagamentos com status approved podem ser estornados.',
                'error' => 'invalid_payment_status',
            ], 422);
        }

        $validated = $request->validate([
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        try {
            $response = $this->gateway->refundPayment(
                $payment->gateway_id ?? $payment->id,
                $validated['reason'] ?? null
            );
        } catch (GatewayException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => $e->errorCode,
            ], $e->statusCode);
        }

        $payment->update([
            'status' => Payment::STATUS_REFUNDED,
            'gateway_response' => $response,
        ]);

        return new PaymentResource($payment->fresh());
    }
}
