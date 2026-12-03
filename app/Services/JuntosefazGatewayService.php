<?php

namespace App\Services;

use App\Exceptions\GatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class JuntosefazGatewayService
{
    private string $baseUrl;
    private ?string $token;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.juntosefaz.url'), '/');
        $this->token = config('services.juntosefaz.token');
        $this->timeout = (int) config('services.juntosefaz.timeout', 10);
    }

    /**
     * Create a payment in the Juntos Se Faz Gateway.
     *
     * @throws GatewayException
     */
    public function createPayment(array $payload): array
    {
        return $this->send('post', '/payments', $payload);
    }

    /**
     * Retrieve a payment from the Juntos Se Faz Gateway.
     *
     * @throws GatewayException
     */
    public function getPayment(string $gatewayId): array
    {
        return $this->send('get', "/payments/{$gatewayId}");
    }

    /**
     * Create a refund in the Juntos Se Faz Gateway.
     *
     * @throws GatewayException
     */
    public function refundPayment(string $gatewayId, ?string $reason = null): array
    {
        $payload = array_filter([
            'payment_id' => $gatewayId,
            'reason' => $reason,
        ], fn ($value) => $value !== null);

        return $this->send('post', '/refunds', $payload);
    }

    private function send(string $method, string $uri, array $payload = []): array
    {
        if (empty($this->token)) {
            throw new GatewayException(
                'Credencial do gateway (JUNTOSEFAZ_GATEWAY_TOKEN) não configurada.',
                503,
                'gateway_not_configured'
            );
        }

        try {
            $request = $this->client();
            /** @var Response $response */
            $response = $method === 'get'
                ? $request->get($uri, $payload)
                : $request->{$method}($uri, $payload);
        } catch (ConnectionException $e) {
            Log::error('Juntos Se Faz Gateway connection error', [
                'uri' => $uri,
                'message' => $e->getMessage(),
            ]);

            throw new GatewayException(
                'Não foi possível conectar ao gateway de pagamentos.',
                504,
                'gateway_timeout'
            );
        }

        if ($response->failed()) {
            $body = $response->json() ?? [];
            $errorCode = $body['error'] ?? 'gateway_error';
            $status = $response->status();

            Log::warning('Juntos Se Faz Gateway returned error', [
                'uri' => $uri,
                'status' => $status,
                'error' => $errorCode,
            ]);

            $mappedStatus = match ($status) {
                401 => 502,
                429 => 429,
                503 => 503,
                default => 502,
            };

            throw new GatewayException(
                "Erro na comunicação com o gateway ({$errorCode}).",
                $mappedStatus,
                $errorCode,
                $body
            );
        }

        return $response->json() ?? [];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken($this->token)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout);
    }
}
