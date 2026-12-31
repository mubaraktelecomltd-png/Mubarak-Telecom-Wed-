<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AddMoneyRequest;
use App\Models\PersonalPaymentNumber;
use App\Models\SmsInboxLog;
use App\Services\AutoAddMoneyService;
use Illuminate\Http\Request;

class PersonalAutoAddMoneyController extends Controller
{
    public function index()
    {
        $numbers = PersonalPaymentNumber::orderBy('id', 'asc')->get();
        $smsLogs = SmsInboxLog::latest()->take(30)->get();
        $requests = AddMoneyRequest::with('level')->latest()->take(30)->get();

        return view('admin.auto-add-money.index', compact('numbers', 'smsLogs', 'requests'));
    }

    public function storeNumber(Request $request)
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
            'instruction_bn' => $data['instruction_bn'] ?? null,
            'min_amount'     => $data['min_amount'],
            'max_amount'     => $data['max_amount'],
            'auto_verify'    => $request->boolean('auto_verify', true),
            'status'         => $request->boolean('status', true),
        ]);

        return back()->with('success', 'নতুন Personal নম্বর সফলভাবে যুক্ত হয়েছে।');
    }

    public function toggleNumber(PersonalPaymentNumber $number)
    {
        $number->update(['status' => !$number->status]);
        return back()->with('success', 'নম্বরের স্ট্যাটাস আপডেট হয়েছে।');
    }

    public function destroyNumber(PersonalPaymentNumber $number)
    {
        $number->delete();
        return back()->with('success', 'নম্বরটি ডিলিট করা হয়েছে।');
    }

    /**
     * Android SMS Forwarder / Modem Webhook থেকে SMS রিসিভ করা
     * POST /api/sms-forwarder/incoming  (message, sender)
     */
    public function receiveSmsWebhook(Request $request, AutoAddMoneyService $autoService)
    {
        $message = (string) ($request->input('message') ?? $request->input('sms') ?? $request->input('body') ?? '');
        $sender  = $request->input('sender') ?? $request->input('from') ?? null;

        if (trim($message) === '') {
            return response()->json(['ok' => false, 'message' => 'Message is empty'], 400);
        }

        $parsed = $autoService->parseSms($message, $sender);

        $smsLog = SmsInboxLog::create([
            'sender'          => $sender,
            'provider'        => $parsed['provider'],
            'trx_id'          => $parsed['trx_id'],
            'customer_number' => $parsed['customer_number'],
            'amount'          => $parsed['amount'],
            'raw_message'     => $message,
            'is_used'         => false,
            'received_at'     => now(),
        ]);

        // আগে থেকে পেন্ডিং থাকা কোনো রিকোয়েস্টের সাথে TrxID + Amount মিললে অটো ক্রেডিট
        $autoCredited = false;
        if (!empty($parsed['trx_id']) && $parsed['amount'] !== null) {
            $pendingReq = AddMoneyRequest::where('status', 'pending')
                ->where('mode', 'personal_auto')
                ->where('trx_id', $parsed['trx_id'])
                ->first();

            if ($pendingReq) {
                $autoCredited = $autoService->tryAutoVerifyPersonalRequest(
                    $pendingReq,
                    function (AddMoneyRequest $req) {
                        // TODO: এখানে আপনার User মডেলের ব্যালেন্স আপডেট যুক্ত করুন:
                        // $user = \App\Models\User::find($req->user_id);
                        // if ($user) {
                        //     if ($req->wallet_type === 'drive') {
                        //         $user->increment('drive_balance', $req->total_credit);
                        //     } else {
                        //         $user->increment('balance', $req->total_credit);
                        //     }
                        // }
                    }
                );
            }
        }

        return response()->json([
            'ok'            => true,
            'sms_id'        => $smsLog->id,
            'parsed'        => $parsed,
            'auto_credited' => $autoCredited,
        ]);
    }

    /**
     * ম্যানুয়াল Approve বা Cancel
     */
    public function manualApprove(AddMoneyRequest $addMoneyRequest)
    {
        if ($addMoneyRequest->status === 'completed') {
            return back()->with('error', 'এই রিকোয়েস্টটি ইতিমধ্যেই Completed হয়েছে।');
        }

        $addMoneyRequest->creditUserWallet(function (AddMoneyRequest $req) {
            // TODO: এখানে আপনার User মডেলের ব্যালেন্স আপডেট যুক্ত করুন
        });

        return back()->with('success', 'রিকোয়েস্ট #' . $addMoneyRequest->id . ' Approve করা হয়েছে।');
    }

    public function manualCancel(AddMoneyRequest $addMoneyRequest)
    {
        if ($addMoneyRequest->status === 'completed') {
            return back()->with('error', 'Completed রিকোয়েস্ট Cancel করা যাবে না।');
        }

        $addMoneyRequest->update([
            'status'     => 'cancelled',
            'admin_note' => 'Cancelled by Admin',
        ]);

        return back()->with('success', 'রিকোয়েস্ট #' . $addMoneyRequest->id . ' Cancel করা হয়েছে।');
    }
}
