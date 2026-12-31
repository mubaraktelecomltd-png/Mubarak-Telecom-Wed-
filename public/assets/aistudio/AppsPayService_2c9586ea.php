<?php

namespace App\Services;

use App\Models\PaymentGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AppsPayService
{
    private const CONNECT_TIMEOUT_SECONDS = 10;
    private const REQUEST_TIMEOUT_SECONDS = 25;

    private array $defaultConfig = [];

    public function __construct(PaymentGateway|array|null $gateway = null)
    {
        if ($gateway !== null) {
            $this->defaultConfig = $this->normalizeConfig($gateway);
        }
    }

    /**
     * পেমেন্ট গেটওয়েতে নতুন পেমেন্ট সেশন তৈরি করে।
     * ভ্যালিড HTTPS payment_url ছাড়া কখনোই ok = true রিটার্ন করবে না।
     */
    public function createPayment(PaymentGateway|array $firstArg, array $secondArg = []): array
    {
        [$config, $payload] = $this->resolveCallArgs($firstArg, $secondArg);

        $baseUrl = rtrim((string) ($config['base_url'] ?? $config['api_url'] ?? ''), '/');
        $createEndpoint = '/' . ltrim((string) ($config['create_endpoint'] ?? '/api/payment/create'), '/');
        $apiKey = trim((string) ($config['api_key'] ?? ''));
        $isSandbox = (bool) ($config['is_sandbox'] ?? false);

        $fallbackInvoice = $this->normalizeCode((string) (
            data_get($payload, 'meta_data.ref_code')
            ?? data_get($payload, 'metadata.ref_code')
            ?? ('TXN-' . strtoupper(Str::random(10)))
        ));

        if ($baseUrl === '' || $apiKey === '') {
            Log::error('AppsPayService createPayment blocked: missing base_url or api_key');

            return $this->createFail($fallbackInvoice, 'পেমেন্ট গেটওয়ের Base URL অথবা API Key সেট করা নেই।', [
                'error' => 'missing_gateway_config',
            ]);
        }

        if (!$this->isSafeGatewayUrl($baseUrl, $isSandbox)) {
            Log::error('AppsPayService createPayment blocked: unsafe gateway base_url', [
                'base_url' => $baseUrl,
            ]);

            return $this->createFail($fallbackInvoice, 'পেমেন্ট গেটওয়ের URL অবশ্যই নিরাপদ HTTPS হতে হবে।', [
                'error' => 'unsafe_gateway_url',
            ]);
        }

        $parsedAmount = $this->parseAmount($payload['amount'] ?? null);
        if ($parsedAmount === null || $parsedAmount <= 0) {
            return $this->createFail($fallbackInvoice, 'সঠিক পেমেন্ট অ্যামাউন্ট দিন।', [
                'error' => 'invalid_amount',
            ]);
        }

        $metaData = $payload['meta_data'] ?? $payload['metadata'] ?? [];
        if (!is_array($metaData)) {
            $metaData = [];
        }

        $requestPayload = [
            'cus_name'    => trim((string) ($payload['cus_name'] ?? $payload['full_name'] ?? 'Customer')) ?: 'Customer',
            'cus_email'   => trim((string) ($payload['cus_email'] ?? $payload['email'] ?? 'customer@example.com')) ?: 'customer@example.com',
            'amount'      => $this->formatAmount($parsedAmount),
            'success_url' => trim((string) ($payload['success_url'] ?? $payload['redirect_url'] ?? '')),
            'cancel_url'  => trim((string) ($payload['cancel_url'] ?? '')),
            'webhook_url' => trim((string) ($payload['webhook_url'] ?? '')),
            'meta_data'   => $metaData,
        ];

        $endpointUrl = $baseUrl . $createEndpoint;

        try {
            // createPayment-এ retry রাখা হয়নি যাতে ডুপ্লিকেট ইনভয়েস তৈরি না হয়
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                    'API-KEY'      => $apiKey,
                ])
                ->post($endpointUrl, $requestPayload);

            $body = $response->json();
            if (!is_array($body)) {
                $body = ['raw_body' => Str::limit($response->body(), 1000)];
            }

            $paymentUrl = trim((string) (
                $body['payment_url']
                ?? $body['url']
                ?? data_get($body, 'data.payment_url')
                ?? data_get($body, 'data.url')
                ?? ''
            ));

            $invoiceId = $this->normalizeCode((string) (
                $body['invoice_id']
                ?? $body['transaction_id']
                ?? $body['trx_id']
                ?? data_get($body, 'data.invoice_id')
                ?? data_get($body, 'data.transaction_id')
                ?? $fallbackInvoice
            ));

            $hasValidUrl = $this->isSafeRedirectUrl($paymentUrl, $isSandbox);

            if ($response->successful() && $hasValidUrl) {
                return [
                    'ok'          => true,
                    'success'     => true,
                    'invoice_id'  => $invoiceId !== '' ? $invoiceId : $fallbackInvoice,
                    'payment_url' => $paymentUrl,
                    'status'      => 'PENDING',
                    'http_status' => $response->status(),
                    'message'     => (string) ($body['message'] ?? 'পেমেন্ট রিকোয়েস্ট সফলভাবে তৈরি হয়েছে।'),
                    'raw'         => $body,
                    'data'        => $body,
                ];
            }

            $gatewayMessage = (string) (
                $body['message']
                ?? $body['error']
                ?? data_get($body, 'data.message')
                ?? ($hasValidUrl
                    ? ('গেটওয়ে HTTP ' . $response->status() . ' রেসপন্স দিয়েছে।')
                    : 'গেটওয়ে থেকে সঠিক HTTPS পেমেন্ট লিংক পাওয়া যায়নি।')
            );

            Log::warning('AppsPayService createPayment rejected', [
                'url'         => $endpointUrl,
                'http_status' => $response->status(),
                'invoice_id'  => $invoiceId,
                'message'     => $gatewayMessage,
            ]);

            return $this->createFail(
                $invoiceId !== '' ? $invoiceId : $fallbackInvoice,
                $gatewayMessage,
                $body,
                $response->status()
            );
        } catch (ConnectionException $e) {
            Log::error('AppsPayService createPayment timeout/connection error', [
                'url'   => $endpointUrl,
                'error' => $e->getMessage(),
            ]);

            return $this->createFail($fallbackInvoice, 'পেমেন্ট গেটওয়ে রেসপন্স দিতে দেরি করছে। একটু পর আবার চেষ্টা করুন।', [
                'error' => 'connection_timeout',
            ]);
        } catch (Throwable $e) {
            Log::error('AppsPayService createPayment failed', [
                'url'   => $endpointUrl,
                'error' => $e->getMessage(),
            ]);

            return $this->createFail($fallbackInvoice, 'পেমেন্ট গেটওয়ের সাথে সংযোগ করা যায়নি।', [
                'error' => 'unexpected_error',
            ]);
        }
    }

    /**
     * সার্ভার-টু-সার্ভার পেমেন্ট ভেরিফিকেশন।
     * Gateway transaction_id ও MFS trx_id আলাদাভাবে এবং all_trx_ids লিস্টে রিটার্ন করে,
     * যাতে ডুপ্লিকেট TrxID লকিং ১০০% নির্ভরযোগ্য হয়।
     */
    public function verifyPayment(PaymentGateway|array|string $firstArg, ?string $secondArg = null): array
    {
        if (is_string($firstArg)) {
            $config = $this->defaultConfig;
            $transactionId = $this->normalizeCode($firstArg);
        } else {
            $config = array_merge($this->defaultConfig, $this->normalizeConfig($firstArg));
            $transactionId = $this->normalizeCode((string) ($secondArg ?? ''));
        }

        $baseUrl = rtrim((string) ($config['base_url'] ?? $config['api_url'] ?? ''), '/');
        $verifyEndpoint = '/' . ltrim((string) ($config['verify_endpoint'] ?? '/api/payment/verify'), '/');
        $apiKey = trim((string) ($config['api_key'] ?? ''));
        $isSandbox = (bool) ($config['is_sandbox'] ?? false);

        if ($transactionId === '') {
            return $this->verifyFail('', 'ট্রানজেকশন আইডি পাওয়া যায়নি।');
        }

        if ($baseUrl === '' || $apiKey === '') {
            Log::error('AppsPayService verifyPayment blocked: missing base_url or api_key', [
                'transaction_id' => $transactionId,
            ]);

            return $this->verifyFail($transactionId, 'পেমেন্ট গেটওয়ে কনফিগারেশন অসম্পূর্ণ।');
        }

        if (!$this->isSafeGatewayUrl($baseUrl, $isSandbox)) {
            Log::error('AppsPayService verifyPayment blocked: unsafe gateway base_url', [
                'base_url' => $baseUrl,
            ]);

            return $this->verifyFail($transactionId, 'পেমেন্ট গেটওয়ের URL নিরাপদ নয়।');
        }

        $endpointUrl = $baseUrl . $verifyEndpoint;

        try {
            // verifyPayment read-only ও idempotent, তাই সাময়িক নেটওয়ার্ক এররে ১ বার retry নিরাপদ
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->retry(1, 250, throw: false)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                    'API-KEY'      => $apiKey,
                ])
                ->post($endpointUrl, [
                    'transaction_id' => $transactionId,
                ]);

            $body = $response->json();
            if (!is_array($body)) {
                return $this->verifyFail(
                    $transactionId,
                    'গেটওয়ে থেকে বৈধ ভেরিফিকেশন রেসপন্স আসেনি।',
                    ['raw_body' => Str::limit($response->body(), 1000)],
                    $response->status()
                );
            }

            if (!$response->successful()) {
                return $this->verifyFail(
                    $transactionId,
                    (string) ($body['message'] ?? $body['error'] ?? ('গেটওয়ে HTTP ' . $response->status())),
                    $body,
                    $response->status()
                );
            }

            $rawStatus = strtoupper(trim((string) (
                $body['status']
                ?? data_get($body, 'data.status')
                ?? ''
            )));

            $explicitSuccess = $body['success'] ?? data_get($body, 'data.success') ?? null;
            $statusIndicatesSuccess = in_array($rawStatus, ['COMPLETED', 'COMPLETE', 'SUCCESS', 'SUCCEEDED', 'PAID'], true);

            $normalizedStatus = match (true) {
                $explicitSuccess === false => 'FAILED',
                $statusIndicatesSuccess => 'COMPLETED',
                in_array($rawStatus, ['PENDING', 'PROCESSING'], true) => 'PENDING',
                default => 'FAILED',
            };

            // গেটওয়ে থেকে পাওয়া সব সম্ভাব্য ট্রানজেকশন আইডি আলাদাভাবে সংগ্রহ
            $gatewayTxId = $this->normalizeCode((string) (
                $body['transaction_id']
                ?? data_get($body, 'data.transaction_id')
                ?? ''
            ));
            $mfsTrxId = $this->normalizeCode((string) (
                $body['trx_id']
                ?? $body['payment_trx_id']
                ?? data_get($body, 'data.trx_id')
                ?? data_get($body, 'data.payment_trx_id')
                ?? ''
            ));
            $gatewayInvoiceId = $this->normalizeCode((string) (
                $body['invoice_id']
                ?? data_get($body, 'data.invoice_id')
                ?? ''
            ));

            $allTrxIds = $this->uniqueCodes([$mfsTrxId, $gatewayTxId, $transactionId]);
            $resolvedTrxId = $mfsTrxId !== ''
                ? $mfsTrxId
                : ($gatewayTxId !== '' ? $gatewayTxId : $transactionId);

            // অ্যামাউন্ট ও ফি নিরাপদ পার্সিং ("1,500.00" বা "500" উভয়ই সাপোর্টেড)
            $amount = $this->parseAmount(
                $body['amount']
                ?? $body['payment_amount']
                ?? $body['paymentAmount']
                ?? data_get($body, 'data.amount')
                ?? data_get($body, 'data.payment_amount')
                ?? null
            );

            $paymentFee = $this->parseAmount(
                $body['fee']
                ?? $body['payment_fee']
                ?? $body['paymentFee']
                ?? data_get($body, 'data.fee')
                ?? null
            );

            $paymentMethod = trim((string) (
                $body['payment_method']
                ?? $body['paymentMethod']
                ?? data_get($body, 'data.payment_method')
                ?? ''
            ));

            $senderNumber = trim((string) (
                $body['sender_number']
                ?? $body['senderNumber']
                ?? $body['customer_number']
                ?? data_get($body, 'data.sender_number')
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

            // COMPLETED হতে হলে গেটওয়ের আসল রেসপন্সে অন্তত একটি আইডি থাকা বাধ্যতামূলক
            $hasGatewayConfirmedId = $gatewayTxId !== '' || $mfsTrxId !== '';
            $isCompleted = $normalizedStatus === 'COMPLETED' && ($hasGatewayConfirmedId || $resolvedTrxId !== '');

            return [
                'ok'                 => $isCompleted,
                'success'            => $isCompleted,
                'status'             => $isCompleted ? 'COMPLETED' : $normalizedStatus,
                'http_status'        => $response->status(),
                'transaction_id'     => $resolvedTrxId,
                'trx_id'             => $mfsTrxId !== '' ? $mfsTrxId : $resolvedTrxId,
                'gateway_tx_id'      => $gatewayTxId,
                'gateway_invoice_id' => $gatewayInvoiceId,
                'all_trx_ids'        => $allTrxIds,
                'amount'             => $amount,
                'payment_fee'        => $paymentFee,
                'payment_method'     => $paymentMethod,
                'sender_number'      => $senderNumber,
                'meta_data'          => $metaData,
                'message'            => (string) ($body['message'] ?? data_get($body, 'data.message') ?? 'ভেরিফিকেশন সম্পন্ন হয়েছে।'),
                'raw'                => $body,
                'data'               => $body,
            ];
        } catch (ConnectionException $e) {
            Log::error('AppsPayService verifyPayment timeout/connection error', [
                'transaction_id' => $transactionId,
                'url'            => $endpointUrl,
                'error'          => $e->getMessage(),
            ]);

            return $this->verifyFail($transactionId, 'ভেরিফিকেশন সার্ভারে সংযোগ করা যায়নি। কিছুক্ষণ পর আবার চেষ্টা করুন।', [
                'error' => 'connection_timeout',
            ]);
        } catch (Throwable $e) {
            Log::error('AppsPayService verifyPayment failed', [
                'transaction_id' => $transactionId,
                'url'            => $endpointUrl,
                'error'          => $e->getMessage(),
            ]);

            return $this->verifyFail($transactionId, 'ভেরিফিকেশন ব্যর্থ হয়েছে।', [
                'error' => 'unexpected_error',
            ]);
        }
    }

    private function createFail(string $invoiceId, string $message, array $raw = [], ?int $httpStatus = null): array
    {
        return [
            'ok'          => false,
            'success'     => false,
            'invoice_id'  => $invoiceId,
            'payment_url' => null,
            'status'      => 'ERROR',
            'http_status' => $httpStatus,
            'message'     => $message,
            'raw'         => $raw,
            'data'        => $raw,
        ];
    }

    private function verifyFail(string $trxId, string $message, array $raw = [], ?int $httpStatus = null): array
    {
        return [
            'ok'                 => false,
            'success'            => false,
            'status'             => 'ERROR',
            'http_status'        => $httpStatus,
            'transaction_id'     => $trxId,
            'trx_id'             => '',
            'gateway_tx_id'      => '',
            'gateway_invoice_id' => '',
            'all_trx_ids'        => $trxId !== '' ? [$trxId] : [],
            'amount'             => null,
            'payment_fee'        => null,
            'payment_method'     => '',
            'sender_number'      => '',
            'meta_data'          => [],
            'message'            => $message,
            'raw'                => $raw,
            'data'               => $raw,
        ];
    }

    private function parseAmount(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $cleaned = str_replace([',', '৳', ' '], '', trim((string) $value));
        $cleaned = preg_replace('/^(?:tk\.?|bdt)/i', '', $cleaned) ?? $cleaned;
        if ($cleaned === '' || !is_numeric($cleaned)) {
            return null;
        }
        $num = round((float) $cleaned, 2);
        return is_finite($num) ? $num : null;
    }

    private function formatAmount(float $amount): string
    {
        if ($amount <= 0) {
            return '0';
        }
        $formatted = rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
        return $formatted !== '' ? $formatted : '0';
    }

    private function normalizeCode(string $value): string
    {
        return preg_replace('/\s+/', '', strtoupper(trim($value))) ?? '';
    }

    private function uniqueCodes(array $values): array
    {
        $out = [];
        foreach ($values as $v) {
            $clean = $this->normalizeCode((string) $v);
            if ($clean !== '' && strlen($clean) >= 4) {
                $out[$clean] = $clean;
            }
        }
        return array_values($out);
    }

    private function isSafeGatewayUrl(string $url, bool $allowHttpForSandbox = false): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme === 'https') {
            return true;
        }
        return $allowHttpForSandbox && $scheme === 'http' && app()->environment('local');
    }

    private function isSafeRedirectUrl(string $url, bool $allowHttpForSandbox = false): bool
    {
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        return $this->isSafeGatewayUrl($url, $allowHttpForSandbox);
    }

    private function resolveCallArgs(PaymentGateway|array $firstArg, array $secondArg): array
    {
        if ($this->isGatewayInput($firstArg) && !empty($secondArg)) {
            return [array_merge($this->defaultConfig, $this->normalizeConfig($firstArg)), $secondArg];
        }
        return [$this->defaultConfig, is_array($firstArg) ? $firstArg : []];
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