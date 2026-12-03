<?php

namespace App\Http\Controllers\Api;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Juntos Se Faz — API de Pagamentos',
    description: 'API REST em Laravel para criação, consulta, listagem e estorno de pagamentos integrada ao Gateway Juntos Se Faz (Staging).'
)]
#[OA\Server(
    url: '/',
    description: 'Servidor local'
)]
#[OA\Tag(
    name: 'Payments',
    description: 'Operações de criação, consulta e estorno de pagamentos'
)]
class OpenApiSpec {}
