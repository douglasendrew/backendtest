# API de Pagamentos — Desafio Técnico Back-end (Laravel)

API REST desenvolvida em Laravel 13 integrada ao **Gateway Juntos Se Faz (Staging)** para criação, consulta, listagem e estorno de pagamentos, com persistência em banco de dados e documentação interativa via **Swagger/OpenAPI**.

## Requisitos

- PHP 8.3+
- Composer 2.x
- Banco de dados relacional (MySQL, PostgreSQL ou SQLite com extensão `pdo_sqlite`)

## Instalação e Execução

1. Instale as dependências:
   ```bash
   composer install
   ```

2. Copie o arquivo de ambiente e gere a chave da aplicação:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Configure o banco de dados e adicione sua credencial do gateway no `.env`:
   ```env
   JUNTOSEFAZ_GATEWAY_URL=https://www.juntosefaz.com.br/gateway/api/v1
   JUNTOSEFAZ_GATEWAY_TOKEN=seu_token_aqui
   ```

4. Execute as migrations:
   ```bash
   php artisan migrate
   ```

5. Gere a documentação Swagger/OpenAPI e inicie o servidor:
   ```bash
   php artisan l5-swagger:generate
   php artisan serve
   ```

6. Acesse o Swagger UI no navegador:
   - `http://127.0.0.1:8000/api/documentation`

## Endpoints Principais

| Método | Rota | Descrição |
| --- | --- | --- |
| `GET` | `/api/payments` | Lista pagamentos com filtros (`status`, `method`, `reference`, `per_page`) |
| `POST` | `/api/payments` | Cria um pagamento no gateway e persiste no banco |
| `GET` | `/api/payments/{id}` | Consulta um pagamento pelo UUID |
| `POST` | `/api/payments/{id}/refund` | Estorna um pagamento com status `approved` |

## Testes Automatizados

```bash
php artisan test
```
