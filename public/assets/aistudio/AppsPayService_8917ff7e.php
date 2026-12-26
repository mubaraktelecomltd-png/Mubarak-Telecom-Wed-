<?php

namespace App\Services;

use App\Models\PaymentGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AppsPayService
{
    private array $defaultConfig = [];

    public function __construct(PaymentGateway|array|null $gateway = null)
    {
        if ($gateway !== null) {
            $this->defaultConfig = $this->normalizeConfig($gateway);
        }
    }

    /**
     * Create payment on Zinpay/AppsPay gateway.
     * Expected fields: cus_name, cus_email, amount (no trailing zeros), success_url, cancel_url, webhook_url, meta_data.
     * Expected headers: Content-Type: application/json, API-KEY: <key>.
     */
    public function createPayment(PaymentGateway|array $firstArg, array $secondArg = []): array
    {
        if ($this->isGatewayInput($firstArg) && !empty($secondArg)) {
            $config = array_merge($this->defaultConfig, $this->normalizeConfig($firstArg));
            $payload = $secondArg;
        } else {
            $config = $this->defaultConfig;
            $payload = is_array($firstArg) ? $firstArg : [];
        }

        $baseUrl = rtrim((string) ($config['base_url'] ?? $config['api_url'] ?? ''), '/');
        $createEndpoint = '/' . ltrim((string) ($config['create_endpoint'] ?? '/api/payment/create'), '/');
        $apiKey = trim((string) ($config['api_key'] ?? ''));
        $fallbackInvoice = (string) (data_get($payload, 'meta_data.ref_code')
            ?? data_get($payload, 'metadata.ref_code')
            ?? ('TXN-' . strtoupper(Str::random(10))));

        if ($baseUrl === '') {
            $testInvoice = 'TEST_' . strtoupper(uniqid());

            return [
                'ok'          => true,
                'success'     => true,
                'test_mode'   => true,
                'invoice_id'  => $testInvoice,
                'payment_url' => null,
                'status'      => 'PENDING',
                'message'     => 'AppsPay টেস্ট পেমেন্ট রিকোয়েস্ট তৈরি হয়েছে (Base URL সেট করা নেই)।',
                'raw'         => ['invoice_id' => $testInvoice, 'status' => 'PENDING'],
                'data'        => ['transaction_id' => $testInvoice, 'status' => 'PENDING'],
            ];
        }

        $amountFormatted = $this->formatAmount($payload['amount'] ?? 0);
        $metaData = $payload['meta_data'] ?? $payload['metadata'] ?? [];
        if (!is_array($metaData)) {
            $metaData = [];
        }

        $requestPayload = [
            'cus_name'    => (string) ($payload['cus_name'] ?? $payload['full_name'] ?? 'Customer'),
            'cus_email'   => (string) ($payload['cus_email'] ?? $payload['email'] ?? 'customer@example.com'),
            'amount'      => $amountFormatted,
            'success_url' => (string) ($payload['success_url'] ?? $payload['redirect_url'] ?? ''),
            'cancel_url'  => (string) ($payload['cancel_url'] ?? ''),
            'webhook_url' => (string) ($payload['webhook_url'] ?? ''),
            'meta_data'   => $metaData,
        ];

        try {
            $headers = [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ];
            if ($apiKey !== '') {
                $headers['API-KEY'] = $apiKey;
            }

            $response = Http::timeout(25)
                ->withHeaders($headers)
                ->post($baseUrl . $createEndpoint, $requestPayload);

            $body = $response->json();
            if (!is_array($body)) {
                $body = ['raw_body' => $response->body()];
            }

            $paymentUrl = $body['payment_url']
                ?? $body['url']
                ?? data_get($body, 'data.payment_url')
                ?? data_get($body, 'data.url');

            $invoiceId = $body['invoice_id']
                ?? $body['transaction_id']
                ?? $body['trx_id']
                ?? data_get($body, 'data.invoice_id')
                ?? data_get($body, 'data.transaction_id')
                ?? $fallbackInvoice;

            $rawStatus = $body['status'] ?? data_get($body, 'data.status') ?? null;
            $isBoolTrue = ($rawStatus === true) || ((string) $rawStatus === '1') || (strtoupper((string) $rawStatus) === 'TRUE');
            $isSuccess = $response->successful() && (!empty($paymentUrl) || $isBoolTrue);

            if ($isSuccess) {
                return [
                    'ok'          => true,
                    'success'     => true,
                    'invoice_id'  => (string) $invoiceId,
                    'payment_url' => $paymentUrl,
                    'status'      => 'PENDING',
                    'message'     => (string) ($body['message'] ?? 'পেমেন্ট রিকোয়েস্ট সফলভাবে তৈরি হয়েছে।'),
                    'raw'         => $body,
                    'data'        => $body,
                ];
            }

            $gatewayMessage = (string) ($body['message']
                ?? $body['error']
                ?? data_get($body, 'data.message')
                ?? ('গেটওয়ে HTTP ' . $response->status() . ' রেসপন্স দিয়েছে।'));

            Log::warning('AppsPayService createPayment rejected', [
                'url'         => $baseUrl . $createEndpoint,
                'http_status' => $response->status(),
                'response'    => $body,
            ]);

            return [
                'ok'          => false,
                'success'     => false,
                'invoice_id'  => (string) $invoiceId,
                'payment_url' => $paymentUrl,
                'status'      => 'ERROR',
                'message'     => $gatewayMessage,
                'raw'         => $body,
                'data'        => $body,
            ];
        } catch (Throwable $e) {
            Log::error('AppsPayService createPayment failed', [
                'error' => $e->getMessage(),
                'url'   => $baseUrl . $createEndpoint,
            ]);

            return [
                'ok'          => false,
                'success'     => false,
                'invoice_id'  => $fallbackInvoice,
                'payment_url' => null,
                'status'      => 'ERROR',
                'message'     => 'AppsPay সার্ভারের সাথে সংযোগ করা যায়নি: ' . $e->getMessage(),
                'raw'         => ['error' => $e->getMessage()],
                'data'        => ['error' => $e->getMessage()],
            ];
        }
    }

    /**
     * Verify payment using {"transaction_id": "..."} against /api/payment/verify.
     * Expected response status: COMPLETED or PENDING or ERROR.
     */
    public function verifyPayment(PaymentGateway|array|string $firstArg, ?string $secondArg = null): array
    {
        if (is_string($firstArg)) {
            $config = $this->defaultConfig;
            $transactionId = trim($firstArg);
        } else {
            $config = array_merge($this->defaultConfig, $this->normalizeConfig($firstArg));
            $transactionId = trim((string) ($secondArg ?? ''));
        }

        $baseUrl = rtrim((string) ($config['base_url'] ?? $config['api_url'] ?? ''), '/');
        $verifyEndpoint = '/' . ltrim((string) ($config['verify_endpoint'] ?? '/api/payment/verify'), '/');
        $apiKey = trim((string) ($config['api_key'] ?? ''));

        if ($baseUrl === '') {
            return [
                'ok'             => true,
                'success'        => true,
                'status'         => 'COMPLETED',
                'transaction_id' => $transactionId,
                'message'        => 'টেস্ট ট্রানজেকশন ভেরিফাইড।',
                'raw'            => ['status' => 'COMPLETED', 'transaction_id' => $transactionId],
                'data'           => ['status' => 'COMPLETED', 'transaction_id' => $transactionId],
            ];
        }

        try {
            $headers = [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ];
            if ($apiKey !== '') {
                $headers['API-KEY'] = $apiKey;
            }

            $response = Http::timeout(25)
                ->withHeaders($headers)
                ->post($baseUrl . $verifyEndpoint, [
                    'transaction_id' => $transactionId,
                ]);

            $body = $response->json();
            if (!is_array($body)) {
                $body = ['raw_body' => $response->body()];
            }

            $rawStatus = strtoupper((string) (
                $body['status']
                ?? data_get($body, 'data.status')
                ?? ''
            ));

            $normalizedStatus = match ($rawStatus) {
                'COMPLETED', 'COMPLETE', 'SUCCESS', 'SUCCEEDED', 'PAID' => 'COMPLETED',
                'PENDING', 'PROCESSING' => 'PENDING',
                'ERROR', 'FAILED', 'FAIL', 'CANCELLED', 'CANCELED' => 'FAILED',
                default => ($rawStatus !== '' ? $rawStatus : 'FAILED'),
            };

            $resolvedTrxId = (string) (
                $body['transaction_id']
                ?? data_get($body, 'data.transaction_id')
                ?? $transactionId
            );

            return [
                'ok'             => $response->successful() && $normalizedStatus === 'COMPLETED',
                'success'        => $response->successful() && $normalizedStatus === 'COMPLETED',
                'status'         => $normalizedStatus,
                'transaction_id' => $resolvedTrxId,
                'message'        => (string) ($body['message'] ?? data_get($body, 'data.message') ?? 'ভেরিফিকেশন সম্পন্ন হয়েছে।'),
                'raw'            => $body,
                'data'           => $body,
            ];
        } catch (Throwable $e) {
            Log::error('AppsPayService verifyPayment failed', [
                'transaction_id' => $transactionId,
                'error'          => $e->getMessage(),
                'url'            => $baseUrl . $verifyEndpoint,
            ]);

            return [
                'ok'             => false,
                'success'        => false,
                'status'         => 'ERROR',
                'transaction_id' => $transactionId,
                'message'        => 'ভেরিফিকেশন ব্যর্থ হয়েছে: ' . $e->getMessage(),
                'raw'            => ['error' => $e->getMessage()],
                'data'           => ['error' => $e->getMessage()],
            ];
        }
    }

    private function formatAmount(mixed $amount): string
    {
        $num = (float) $amount;
        if ($num <= 0) {
            return '0';
        }
        $formatted = rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.');
        return $formatted !== '' ? $formatted : '0';
    }

    private function isGatewayInput(mixed $value): bool
    {
        if ($value instanceof PaymentGateway) {
            return true;
        }

        if (!is_array($value)) {
            return false;
        }

        return array_key_exists('base_url', $value)
            || array_key_exists('api_url', $value)
            || array_key_exists('api_key', $value)
            || array_key_exists('create_endpoint', $value)
            || array_key_exists('verify_endpoint', $value);
    }

    private function normalizeConfig(PaymentGateway|array $gateway): array
    {
        if ($gateway instanceof PaymentGateway) {
            $attrs = $gateway->getAttributes();

            return [
                'base_url'        => (string) ($attrs['base_url'] ?? $attrs['api_url'] ?? $gateway->base_url ?? ''),
                'create_endpoint' => (string) ($attrs['create_endpoint'] ?? $gateway->create_endpoint ?? '/api/payment/create'),
                'verify_endpoint' => (string) ($attrs['verify_endpoint'] ?? $gateway->verify_endpoint ?? '/api/payment/verify'),
                'api_key'         => (string) ($attrs['api_key'] ?? $attrs['brand_api_key'] ?? $gateway->api_key ?? ''),
                'secret_key'      => (string) ($attrs['secret_key'] ?? $gateway->secret_key ?? ''),
                'is_sandbox'      => (bool) ($attrs['is_sandbox'] ?? $gateway->is_sandbox ?? false),
            ];
        }

        return $gateway;
    }
}
