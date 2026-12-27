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

        // কখনোই ভুয়া/টেস্ট সাকসেস রিটার্ন করা হবে না
        if ($baseUrl === '' || $apiKey === '') {
            Log::error('AppsPayService createPayment blocked: missing base_url or api_key');

            return [
                'ok'          => false,
                'success'     => false,
                'invoice_id'  => $fallbackInvoice,
                'payment_url' => null,
                'status'      => 'ERROR',
                'message'     => 'পেমেন্ট গেটওয়ের Base URL অথবা API Key সেট করা নেই।',
                'raw'         => ['error' => 'missing_gateway_config'],
                'data'        => ['error' => 'missing_gateway_config'],
            ];
        }

        $amountFormatted = $this->formatAmount($payload['amount'] ?? 0);
        if ((float) $amountFormatted <= 0) {
            return [
                'ok'          => false,
                'success'     => false,
                'invoice_id'  => $fallbackInvoice,
                'payment_url' => null,
                'status'      => 'ERROR',
                'message'     => 'সঠিক পেমেন্ট অ্যামাউন্ট দিন।',
                'raw'         => ['error' => 'invalid_amount'],
                'data'        => ['error' => 'invalid_amount'],
            ];
        }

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
            $response = Http::timeout(25)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                    'API-KEY'      => $apiKey,
                ])
                ->post($baseUrl . $createEndpoint, $requestPayload);

            $body = $response->json();
            if (!is_array($body)) {
                $body = ['raw_body' => $response->body()];
            }

            $paymentUrl = trim((string) (
                $body['payment_url']
                ?? $body['url']
                ?? data_get($body, 'data.payment_url')
                ?? data_get($body, 'data.url')
                ?? ''
            ));

            $invoiceId = trim((string) (
                $body['invoice_id']
                ?? $body['transaction_id']
                ?? $body['trx_id']
                ?? data_get($body, 'data.invoice_id')
                ?? data_get($body, 'data.transaction_id')
                ?? $fallbackInvoice
            ));

            // ভ্যালিড HTTPS payment_url ছাড়া কখনোই ok = true হবে না
            $hasValidUrl = $paymentUrl !== '' && str_starts_with(strtolower($paymentUrl), 'https://');

            if ($response->successful() && $hasValidUrl) {
                return [
                    'ok'          => true,
                    'success'     => true,
                    'invoice_id'  => $invoiceId !== '' ? $invoiceId : $fallbackInvoice,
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
                ?? ($hasValidUrl ? ('গেটওয়ে HTTP ' . $response->status() . ' রেসপন্স দিয়েছে।') : 'গেটওয়ে থেকে সঠিক পেমেন্ট লিংক পাওয়া যায়নি।'));

            Log::warning('AppsPayService createPayment rejected', [
                'url'         => $baseUrl . $createEndpoint,
                'http_status' => $response->status(),
                'response'    => $body,
            ]);

            return [
                'ok'          => false,
                'success'     => false,
                'invoice_id'  => $invoiceId !== '' ? $invoiceId : $fallbackInvoice,
                'payment_url' => null,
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
                'message'     => 'AppsPay সার্ভারের সাথে সংযোগ করা যায়নি।',
                'raw'         => ['error' => $e->getMessage()],
                'data'        => ['error' => $e->getMessage()],
            ];
        }
    }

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

        if ($transactionId === '') {
            return $this->verifyFail('', 'ট্রানজেকশন আইডি পাওয়া যায়নি।');
        }

        // base_url বা api_key না থাকলে কখনোই COMPLETED হবে না
        if ($baseUrl === '' || $apiKey === '') {
            Log::error('AppsPayService verifyPayment blocked: missing base_url or api_key', [
                'transaction_id' => $transactionId,
            ]);
            return $this->verifyFail($transactionId, 'পেমেন্ট গেটওয়ে কনফিগারেশন অসম্পূর্ণ।');
        }

        try {
            $response = Http::timeout(25)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                    'API-KEY'      => $apiKey,
                ])
                ->post($baseUrl . $verifyEndpoint, [
                    'transaction_id' => $transactionId,
                ]);

            $body = $response->json();
            if (!is_array($body)) {
                return $this->verifyFail($transactionId, 'গেটওয়ে থেকে বৈধ ভেরিফিকেশন রেসপন্স আসেনি।', ['raw_body' => $response->body()]);
            }

            if (!$response->successful()) {
                return $this->verifyFail(
                    $transactionId,
                    (string) ($body['message'] ?? ('গেটওয়ে HTTP ' . $response->status())),
                    $body
                );
            }

            $rawStatus = strtoupper(trim((string) (
                $body['status']
                ?? data_get($body, 'data.status')
                ?? ''
            )));

            $normalizedStatus = match ($rawStatus) {
                'COMPLETED', 'COMPLETE', 'SUCCESS', 'SUCCEEDED', 'PAID' => 'COMPLETED',
                'PENDING', 'PROCESSING' => 'PENDING',
                default => 'FAILED',
            };

            $resolvedTrxId = trim((string) (
                $body['transaction_id']
                ?? $body['trx_id']
                ?? data_get($body, 'data.transaction_id')
                ?? data_get($body, 'data.trx_id')
                ?? $transactionId
            ));

            $rawAmount = $body['amount']
                ?? $body['payment_amount']
                ?? data_get($body, 'data.amount')
                ?? data_get($body, 'data.payment_amount')
                ?? null;

            $amount = is_numeric($rawAmount) ? round((float) $rawAmount, 2) : null;

            $paymentMethod = trim((string) (
                $body['payment_method']
                ?? $body['paymentMethod']
                ?? data_get($body, 'data.payment_method')
                ?? ''
            ));

            $metaData = $body['meta_data']
                ?? $body['metadata']
                ?? data_get($body, 'data.meta_data')
                ?? data_get($body, 'data.metadata')
                ?? [];

            if (is_string($metaData)) {
                $decoded = json_decode($metaData, true);
                $metaData = is_array($decoded) ? $decoded : [];
            } elseif (!is_array($metaData)) {
                $metaData = [];
            }

            $isCompleted = $normalizedStatus === 'COMPLETED' && $resolvedTrxId !== '';

            return [
                'ok'             => $isCompleted,
                'success'        => $isCompleted,
                'status'         => $isCompleted ? 'COMPLETED' : $normalizedStatus,
                'transaction_id' => $resolvedTrxId,
                'amount'         => $amount,
                'payment_method' => $paymentMethod,
                'meta_data'      => $metaData,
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

            return $this->verifyFail($transactionId, 'ভেরিফিকেশন ব্যর্থ হয়েছে।', ['error' => $e->getMessage()]);
        }
    }

    private function verifyFail(string $trxId, string $message, array $raw = []): array
    {
        return [
            'ok'             => false,
            'success'        => false,
            'status'         => 'ERROR',
            'transaction_id' => $trxId,
            'amount'         => null,
            'payment_method' => '',
            'meta_data'      => [],
            'message'        => $message,
            'raw'            => $raw,
            'data'           => $raw,
        ];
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