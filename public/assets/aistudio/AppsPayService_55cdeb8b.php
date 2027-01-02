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
     * Creates a payment session on the gateway.
     * Never returns ok = true without a valid HTTPS payment_url.
     */
    public function createPayment(PaymentGateway|array $firstArg, array $secondArg = []): array
    {
        [$config, $payload] = $this->resolveCallArgs($firstArg, $secondArg);

        $baseUrl = rtrim((string) ($config['base_url'] ?? $config['api_url'] ?? ''), '/');
        $createEndpoint = $this->normalizeEndpointPath((string) ($config['create_endpoint'] ?? '/api/payment/create'));
        $apiKey = trim((string) ($config['api_key'] ?? ''));
        $isSandbox = (bool) ($config['is_sandbox'] ?? false);

        $fallbackInvoice = $this->normalizeCode((string) (
            data_get($payload, 'meta_data.ref_code')
            ?? data_get($payload, 'metadata.ref_code')
            ?? ('TXN-' . strtoupper(Str::random(10)))
        ));

        if ($baseUrl === '' || $apiKey === '') {
            Log::error('AppsPayService createPayment blocked: missing base_url or api_key');

            return $this->createFail($fallbackInvoice, 'Payment gateway Base URL or API Key is not configured.', [
                'error' => 'missing_gateway_config',
            ]);
        }

        if ($createEndpoint === null) {
            Log::error('AppsPayService createPayment blocked: invalid create_endpoint');

            return $this->createFail($fallbackInvoice, 'Payment gateway create endpoint path is invalid.', [
                'error' => 'invalid_create_endpoint',
            ]);
        }

        if (!$this->isSafeGatewayUrl($baseUrl, $isSandbox)) {
            Log::error('AppsPayService createPayment blocked: unsafe gateway base_url', [
                'base_url' => $baseUrl,
            ]);

            return $this->createFail($fallbackInvoice, 'Payment gateway URL must use HTTPS.', [
                'error' => 'unsafe_gateway_url',
            ]);
        }

        $parsedAmount = $this->parseAmount($payload['amount'] ?? null);
        if ($parsedAmount === null || $parsedAmount <= 0) {
            return $this->createFail($fallbackInvoice, 'Please enter a valid payment amount.', [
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
            // No retry on createPayment to prevent duplicate gateway invoices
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
                    'message'     => (string) ($body['message'] ?? 'Payment request created successfully.'),
                    'raw'         => $body,
                    'data'        => $body,
                ];
            }

            $gatewayMessage = (string) (
                $body['message']
                ?? $body['error']
                ?? data_get($body, 'data.message')
                ?? ($hasValidUrl
                    ? ('Gateway returned HTTP ' . $response->status() . '.')
                    : 'Gateway did not return a valid HTTPS payment URL.')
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

            return $this->createFail($fallbackInvoice, 'Payment gateway timed out. Please try again shortly.', [
                'error' => 'connection_timeout',
            ]);
        } catch (Throwable $e) {
            Log::error('AppsPayService createPayment failed', [
                'url'   => $endpointUrl,
                'error' => $e->getMessage(),
            ]);

            return $this->createFail($fallbackInvoice, 'Unable to connect to the payment gateway.', [
                'error' => 'unexpected_error',
            ]);
        }
    }

    /**
     * Strict server-to-server payment verification.
     * Separates gateway invoice/transaction ID from the real MFS TrxID and never echoes
     * the input invoice ID as trx_id.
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
        $verifyEndpoint = $this->normalizeEndpointPath((string) ($config['verify_endpoint'] ?? '/api/payment/verify'));
        $apiKey = trim((string) ($config['api_key'] ?? ''));
        $isSandbox = (bool) ($config['is_sandbox'] ?? false);

        if ($transactionId === '') {
            return $this->verifyFail('', 'Transaction ID is missing.');
        }

        if ($baseUrl === '' || $apiKey === '') {
            Log::error('AppsPayService verifyPayment blocked: missing base_url or api_key', [
                'transaction_id' => $transactionId,
            ]);

            return $this->verifyFail($transactionId, 'Payment gateway configuration is incomplete.');
        }

        if ($verifyEndpoint === null) {
            Log::error('AppsPayService verifyPayment blocked: invalid verify_endpoint');

            return $this->verifyFail($transactionId, 'Payment gateway verify endpoint path is invalid.');
        }

        if (!$this->isSafeGatewayUrl($baseUrl, $isSandbox)) {
            Log::error('AppsPayService verifyPayment blocked: unsafe gateway base_url', [
                'base_url' => $baseUrl,
            ]);

            return $this->verifyFail($transactionId, 'Payment gateway URL is not safe.');
        }

        $endpointUrl = $baseUrl . $verifyEndpoint;

        try {
            // Read-only verify is safe to retry once on transient network failures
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
                    'Gateway did not return a valid JSON verification response.',
                    ['raw_body' => Str::limit($response->body(), 1000)],
                    $response->status()
                );
            }

            if (!$response->successful()) {
                return $this->verifyFail(
                    $transactionId,
                    (string) ($body['message'] ?? $body['error'] ?? ('Gateway returned HTTP ' . $response->status() . '.')),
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

            $gatewayTxId = $this->normalizeCode((string) (
                $body['transaction_id']
                ?? data_get($body, 'data.transaction_id')
                ?? ''
            ));

            $gatewayInvoiceId = $this->normalizeCode((string) (
                $body['invoice_id']
                ?? data_get($body, 'data.invoice_id')
                ?? ''
            ));

            $invoiceExclusions = $this->uniqueCodes([$transactionId, $gatewayInvoiceId]);

            // Strictly extract explicit real MFS TrxIDs (never reuse invoice ID as trx_id)
            $explicitMfsCandidates = $this->uniqueCodes([
                $body['trx_id'] ?? '',
                $body['payment_trx_id'] ?? '',
                $body['mfs_trx_id'] ?? '',
                $body['gateway_trx_id'] ?? '',
                data_get($body, 'data.trx_id', ''),
                data_get($body, 'data.payment_trx_id', ''),
                data_get($body, 'data.mfs_trx_id', ''),
                data_get($body, 'data.reference_trx_id', ''),
                data_get($body, 'payment_details.trx_id', ''),
            ]);

            $realMfsCandidates = array_values(array_filter(
                $explicitMfsCandidates,
                static fn (string $id): bool => !in_array($id, $invoiceExclusions, true)
            ));

            $mfsTrxId = $realMfsCandidates[0] ?? '';
            $hasRealMfsTrx = $mfsTrxId !== '';

            $allTrxIds = $this->uniqueCodes(array_merge($realMfsCandidates, [$gatewayTxId, $gatewayInvoiceId, $transactionId]));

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

            $hasGatewayConfirmedId = $gatewayTxId !== '' || $hasRealMfsTrx;
            $hasValidAmount = $amount !== null && $amount > 0;

            // Fail-closed: only mark ok = true when gateway confirms ID, positive amount, and distinct real MFS TrxID
            $isStrictlyCompleted = $normalizedStatus === 'COMPLETED'
                && $hasGatewayConfirmedId
                && $hasValidAmount
                && $hasRealMfsTrx;

            if ($normalizedStatus === 'COMPLETED' && !$isStrictlyCompleted) {
                Log::warning('AppsPayService verifyPayment blocked unverified COMPLETED response', [
                    'queried_id'       => $transactionId,
                    'gateway_tx_id'    => $gatewayTxId,
                    'gateway_invoice'  => $gatewayInvoiceId,
                    'has_real_mfs_trx' => $hasRealMfsTrx,
                    'amount'           => $amount,
                    'raw_keys'         => array_keys($body),
                ]);

                return [
                    'ok'                 => false,
                    'success'            => false,
                    'status'             => 'UNVERIFIED_GATEWAY_RESPONSE',
                    'http_status'        => $response->status(),
                    'transaction_id'     => $gatewayTxId !== '' ? $gatewayTxId : $transactionId,
                    'trx_id'             => $mfsTrxId,
                    'payment_trx_id'     => $mfsTrxId,
                    'gateway_tx_id'      => $gatewayTxId,
                    'gateway_invoice_id' => $gatewayInvoiceId,
                    'has_real_mfs_trx'   => $hasRealMfsTrx,
                    'all_trx_ids'        => $allTrxIds,
                    'amount'             => $amount,
                    'payment_fee'        => $paymentFee,
                    'payment_method'     => $paymentMethod,
                    'sender_number'      => $senderNumber,
                    'meta_data'          => $metaData,
                    'message'            => 'Gateway returned COMPLETED without a verified amount or distinct MFS Transaction ID.',
                    'raw'                => $body,
                    'data'               => $body,
                ];
            }

            return [
                'ok'                 => $isStrictlyCompleted,
                'success'            => $isStrictlyCompleted,
                'status'             => $isStrictlyCompleted ? 'COMPLETED' : $normalizedStatus,
                'http_status'        => $response->status(),
                'transaction_id'     => $gatewayTxId !== '' ? $gatewayTxId : $transactionId,
                'trx_id'             => $mfsTrxId,
                'payment_trx_id'     => $mfsTrxId,
                'gateway_tx_id'      => $gatewayTxId,
                'gateway_invoice_id' => $gatewayInvoiceId,
                'has_real_mfs_trx'   => $hasRealMfsTrx,
                'all_trx_ids'        => $allTrxIds,
                'amount'             => $amount,
                'payment_fee'        => $paymentFee,
                'payment_method'     => $paymentMethod,
                'sender_number'      => $senderNumber,
                'meta_data'          => $metaData,
                'message'            => (string) ($body['message'] ?? data_get($body, 'data.message') ?? 'Verification completed.'),
                'raw'                => $body,
                'data'               => $body,
            ];
        } catch (ConnectionException $e) {
            Log::error('AppsPayService verifyPayment timeout/connection error', [
                'transaction_id' => $transactionId,
                'url'            => $endpointUrl,
                'error'          => $e->getMessage(),
            ]);

            return $this->verifyFail($transactionId, 'Unable to reach verification server. Please try again shortly.', [
                'error' => 'connection_timeout',
            ]);
        } catch (Throwable $e) {
            Log::error('AppsPayService verifyPayment failed', [
                'transaction_id' => $transactionId,
                'url'            => $endpointUrl,
                'error'          => $e->getMessage(),
            ]);

            return $this->verifyFail($transactionId, 'Payment verification failed.', [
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
            'payment_trx_id'     => '',
            'gateway_tx_id'      => '',
            'gateway_invoice_id' => '',
            'has_real_mfs_trx'   => false,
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
        $ascii = $this->toAsciiDigits((string) $value);
        $cleaned = str_replace([',', '৳', ' '], '', trim($ascii));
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

    private function toAsciiDigits(string $input): string
    {
        return strtr($input, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }

    private function normalizeCode(string $value): string
    {
        $ascii = $this->toAsciiDigits($value);
        return preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', strtoupper(trim($ascii))) ?? '';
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

    private function normalizeEndpointPath(string $path): ?string
    {
        $clean = trim($path);
        if ($clean === '' || str_contains($clean, '://') || str_contains($clean, '..')) {
            return null;
        }
        return '/' . ltrim($clean, '/');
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