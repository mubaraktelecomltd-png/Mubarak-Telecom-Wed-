<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewayTransaction;
use App\Models\PaymentGateway;
use App\Models\PersonalPaymentNumber;
use App\Services\AppsPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentGatewayController extends Controller
{
    public function index()
    {
        $gateways = PaymentGateway::orderBy('id', 'asc')->get();
        if ($gateways->isEmpty()) {
            $gateways = collect([
                PaymentGateway::create([
                    'code'            => 'appspay',
                    'name'            => 'AppsPay Auto Gateway (appspay.mubkbd.top)',
                    'base_url'        => 'https://appspay.mubkbd.top',
                    'create_endpoint' => '/api/payment/create',
                    'verify_endpoint' => '/api/payment/verify',
                    'is_sandbox'      => false,
                    'status'          => true,
                ]),
            ]);
        }

        $personalNumbers = PersonalPaymentNumber::orderBy('id', 'asc')->get();

        $transactions = GatewayTransaction::with('gateway')
            ->latest()
            ->take(25)
            ->get();

        $stats = [
            'gateway_count'  => $gateways->count(),
            'personal_count' => $personalNumbers->count(),
            'completed_tx'   => GatewayTransaction::where('gateway_status', 'COMPLETED')->count(),
            'total_amount'   => GatewayTransaction::where('gateway_status', 'COMPLETED')->sum('amount'),
        ];

        return view('admin.payment-gateway.index', compact(
            'gateways',
            'personalNumbers',
            'transactions',
            'stats'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code'            => 'required|string|max:60|alpha_dash|unique:payment_gateways,code',
            'name'            => 'required|string|max:120',
            'base_url'        => 'required|url|max:255',
            'create_endpoint' => 'required|string|max:255',
            'verify_endpoint' => 'required|string|max:255',
            'api_key'         => 'nullable|string|max:255',
            'is_sandbox'      => 'nullable|boolean',
            'status'          => 'nullable|boolean',
        ]);

        PaymentGateway::create([
            'code'            => strtolower(trim($data['code'])),
            'name'            => trim($data['name']),
            'base_url'        => rtrim($data['base_url'], '/'),
            'create_endpoint' => '/' . ltrim($data['create_endpoint'], '/'),
            'verify_endpoint' => '/' . ltrim($data['verify_endpoint'], '/'),
            'api_key'         => $data['api_key'] !== null ? trim($data['api_key']) : null,
            'is_sandbox'      => $request->boolean('is_sandbox'),
            'status'          => $request->boolean('status', true),
        ]);

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', 'নতুন অটো পেমেন্ট গেটওয়ে সফলভাবে যুক্ত হয়েছে।');
    }

    public function update(Request $request, PaymentGateway $paymentGateway)
    {
        $data = $request->validate([
            'name'            => 'required|string|max:120',
            'base_url'        => 'required|url|max:255',
            'create_endpoint' => 'required|string|max:255',
            'verify_endpoint' => 'required|string|max:255',
            'api_key'         => 'nullable|string|max:255',
            'is_sandbox'      => 'nullable|boolean',
            'status'          => 'nullable|boolean',
        ]);

        $paymentGateway->update([
            'name'            => $data['name'],
            'base_url'        => rtrim($data['base_url'], '/'),
            'create_endpoint' => '/' . ltrim($data['create_endpoint'], '/'),
            'verify_endpoint' => '/' . ltrim($data['verify_endpoint'], '/'),
            'api_key'         => $data['api_key'] !== null ? trim($data['api_key']) : $paymentGateway->api_key,
            'is_sandbox'      => $request->boolean('is_sandbox'),
            'status'          => $request->boolean('status'),
        ]);

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', $paymentGateway->name . ' গেটওয়ে আপডেট হয়েছে।');
    }

    public function destroy(PaymentGateway $paymentGateway)
    {
        if ($paymentGateway->code === 'appspay') {
            return redirect()
                ->route('admin.gateway.all')
                ->with('error', 'ডিফল্ট AppsPay গেটওয়ে ডিলিট করা যাবে না, চাইলে Inactive করে রাখুন।');
        }

        $paymentGateway->delete();

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', 'পেমেন্ট গেটওয়েটি ডিলিট করা হয়েছে।');
    }

    public function storePersonalNumber(Request $request)
    {
        $data = $request->validate([
            'provider'       => 'required|string|max:30',
            'account_type'   => 'required|string|max:30',
            'phone_number'   => 'required|string|max:25',
            'instruction_bn' => 'nullable|string|max:255',
            'min_amount'     => 'required|numeric|min:1',
            'max_amount'     => 'required|numeric|gte:min_amount',
            'auto_verify'    => 'nullable|boolean',
            'status'         => 'nullable|boolean',
        ]);

        PersonalPaymentNumber::create([
            'provider'       => strtolower(trim($data['provider'])),
            'account_type'   => trim($data['account_type']),
            'phone_number'   => trim($data['phone_number']),
            'instruction_bn' => $data['instruction_bn'] ?? 'Send Money করে TrxID ও Sender Number দিন।',
            'min_amount'     => $data['min_amount'],
            'max_amount'     => $data['max_amount'],
            'auto_verify'    => $request->boolean('auto_verify', true),
            'status'         => $request->boolean('status', true),
        ]);

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', 'নতুন পার্সোনাল নম্বর সফলভাবে যুক্ত হয়েছে।');
    }

    public function updatePersonalNumber(Request $request, PersonalPaymentNumber $personalNumber)
    {
        $data = $request->validate([
            'provider'       => 'required|string|max:30',
            'account_type'   => 'required|string|max:30',
            'phone_number'   => 'required|string|max:25',
            'instruction_bn' => 'nullable|string|max:255',
            'min_amount'     => 'required|numeric|min:1',
            'max_amount'     => 'required|numeric|gte:min_amount',
            'auto_verify'    => 'nullable|boolean',
            'status'         => 'nullable|boolean',
        ]);

        $personalNumber->update([
            'provider'       => strtolower(trim($data['provider'])),
            'account_type'   => trim($data['account_type']),
            'phone_number'   => trim($data['phone_number']),
            'instruction_bn' => $data['instruction_bn'] ?? null,
            'min_amount'     => $data['min_amount'],
            'max_amount'     => $data['max_amount'],
            'auto_verify'    => $request->boolean('auto_verify'),
            'status'         => $request->boolean('status'),
        ]);

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', $personalNumber->phone_number . ' নম্বরটি আপডেট হয়েছে।');
    }

    public function destroyPersonalNumber(PersonalPaymentNumber $personalNumber)
    {
        $personalNumber->delete();

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', 'পার্সোনাল নম্বরটি ডিলিট করা হয়েছে।');
    }

    public function testCreate(Request $request, PaymentGateway $paymentGateway)
    {
        $data = $request->validate([
            'cus_name'    => 'required|string|max:120',
            'cus_email'   => 'required|email|max:120',
            'amount'      => 'required|numeric|min:1',
            'wallet_type' => 'required|in:main,drive',
        ]);

        $refCode = 'TXN-' . strtoupper(Str::random(10));
        $service = new AppsPayService($paymentGateway);

        $result = $service->createPayment([
            'cus_name'    => $data['cus_name'],
            'cus_email'   => $data['cus_email'],
            'amount'      => (float) $data['amount'],
            'success_url' => url('/api/v1/payments/appspay/success'),
            'cancel_url'  => url('/api/v1/payments/appspay/cancel'),
            'webhook_url' => url('/api/v1/payments/appspay/webhook'),
            'meta_data'   => [
                'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                'ref_code'    => $refCode,
                'wallet_type' => $data['wallet_type'],
                'source'      => 'admin_test',
            ],
        ]);

        $invoiceId = $result['invoice_id'] ?? $refCode;

        $tx = GatewayTransaction::create([
            'payment_gateway_id' => $paymentGateway->id,
            'invoice_id'         => $invoiceId,
            'wallet_type'        => $data['wallet_type'],
            'cus_name'           => $data['cus_name'],
            'cus_email'          => $data['cus_email'],
            'amount'             => (float) $data['amount'],
            'bonus_amount'       => 0.00,
            'total_credit'       => (float) $data['amount'],
            'payment_url'        => $result['payment_url'] ?? null,
            'gateway_status'     => $result['ok'] ? 'PENDING' : 'ERROR',
            'meta_data'          => [
                'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                'ref_code'    => $refCode,
                'wallet_type' => $data['wallet_type'],
            ],
            'raw_response'       => $result['raw'] ?? ['error' => $result['message'] ?? 'Unknown error'],
        ]);

        if (!$result['ok']) {
            return redirect()
                ->route('admin.gateway.all')
                ->with('error', $result['message'] ?? 'টেস্ট পেমেন্ট তৈরি করা যায়নি।');
        }

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', 'টেস্ট পেমেন্ট তৈরি হয়েছে! Invoice: ' . $tx->invoice_id)
            ->with('test_payment_url', $result['payment_url']);
    }

    public function verifyTransaction(GatewayTransaction $transaction)
    {
        if (empty($transaction->invoice_id)) {
            return redirect()
                ->route('admin.gateway.all')
                ->with('error', 'এই ট্রানজেকশনের কোনো Invoice ID পাওয়া যায়নি।');
        }

        $service = new AppsPayService($transaction->gateway);
        $verify = $service->verifyPayment($transaction->invoice_id);

        $transaction->update([
            'gateway_status' => $verify['status'],
            'raw_response'   => $verify['raw'],
            'verified_at'    => now(),
        ]);

        return redirect()
            ->route('admin.gateway.all')
            ->with('success', 'Invoice #' . $transaction->invoice_id . ' এর বর্তমান স্ট্যাটাস: ' . $verify['status']);
    }
}
