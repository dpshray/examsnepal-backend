<?php

namespace App\Services;

use App\Enums\PaymentStatusEnum;
use App\Models\Subscriber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class ConnectIPSService
{
    private $merchant_id, $app_id, $pfxPath, $basic_auth_password, $app_name, $url, $key_file_password, $validation_url = null;

    public function __construct()
    {
        $this->merchant_id = config('services.connectips.merchant_id');
        $this->app_id = config('services.connectips.app_id');
        $this->app_name = config('services.connectips.app_name');
        $this->url = config('services.connectips.url');
        $this->validation_url = config('services.connectips.validation_url');
        $this->basic_auth_password = config('services.connectips.basic_auth_password');
        $this->key_file_password = config('services.connectips.keyfile_password');
        // $pfxPath = storage_path('certs/CREDITOR.key'); #TEST
        $this->pfxPath = storage_path('certs/live/DWORKIT_LIVE.key'); #LIVE

    }

    public function initiateTransaction(array $data){
        // dd($data);
        $pfxPath = $this->pfxPath;
        if (!file_exists($pfxPath)) {
            throw new \Exception("PFX file not found at: $pfxPath");
        }

        $pfxPassword = $this->key_file_password;
        $privateKey = openssl_pkey_get_private(file_get_contents($pfxPath), $pfxPassword);
        // $pfxPath = storage_path('certs/CREDITOR.pfx');

        // $transactionID = 'TXN' . date('YmdHis') . rand(1000, 9999);
        $transactionID = Subscriber::newTransactionId();
        $transactionDateCarbon = now(); 
        $transactionDate = $transactionDateCarbon->format('d-m-Y');
        $REF_ID = uniqid('REF-');
        $price = $data['price'];
        $paid = $data['paid'];
        $paid_in_paisa = (int) round($paid * 100);
        $REMARKS = uniqid('RMKS-');
        $PARTICULAR = uniqid('PART-');
        $currency = 'NPR';

        $dataString = "MERCHANTID={$this->merchant_id},APPID={$this->app_id},APPNAME={$this->app_name},TXNID={$transactionID},TXNDATE={$transactionDate},TXNCRNCY={$currency},TXNAMT={$paid_in_paisa},REFERENCEID={$REF_ID},REMARKS={$REMARKS},PARTICULARS={$PARTICULAR},TOKEN=TOKEN";
        $signature = '';
        openssl_sign($dataString, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        $token = base64_encode($signature);

        // Subscriber::
        $student = Auth::user();
        $subscribe = $student->subscribed;
        // $price = $data['price'];
        // $paid = $data['paid'];

        $start_date = $transactionDateCarbon; #DEFAULT
        $end_date = $transactionDateCarbon->copy()->addMonths($data['month']); #DEFAULT
        if ($subscribe) { #if has previous active subscribe
            $start_date = $subscribe->start_date; 
            $end_date = $subscribe->end_date->copy()->addMonths($data['month']);
            // $price = $data['price'] + $subscribe->price;
            // $paid = $data['paid'] + $subscribe->paid;
            // dd([$data['paid'] , $subscribe->paid]);
        }
        // dd([
        //     'subscription_type_id' => $data['subscription_type_id'],
        //     'transaction_id' => $transactionID,
        //     'promo_code_id' => $data['promo_code_id'],
        //     'start_date' => $start_date,
        //     'end_date' => $end_date,
        //     'price' => $price,
        //     'paid' => $paid,
        //     'subscribed_at' => now()->format('Y-m-d H:i:s'),
        //     'data' => json_encode($response), #XTRA
        //     'status' => 0,
        //     'payment_status' => PaymentStatusEnum::PAYMENT_INIT->value,
        //     'student_profile_id' => Auth::id()
        // ]);

        $response = [
            'transaction_id' => $transactionID,
            'transaction_date' => $transactionDate,
            'ref_id' => $REF_ID,
            'remarks' => $REMARKS,
            'particular' => $PARTICULAR,
            'price' => $paid_in_paisa,
            'currency' => $currency,
            'token' => $token,
        ];

        DB::table('subscribers')->insert(
            [
                'subscription_type_id' => $data['subscription_type_id'],
                'transaction_id' => $transactionID,
                'promo_code_id' => $data['promo_code_id'],
                'start_date' => $start_date,
                'end_date' => $end_date,
                'price' => $price,
                'paid' => $paid,
                'paid_in_paisa' => $paid_in_paisa,
                'subscribed_at' => now()->format('Y-m-d H:i:s'),
                'data' => json_encode($response), #XTRA
                'status' => 0,
                'payment_status' => PaymentStatusEnum::PAYMENT_INIT->value,
                'student_profile_id' => Auth::id()
            ]
        );

        $response['merchant_id'] = $this->merchant_id;
        $response['app_id'] = $this->app_id;
        $response['app_name'] = $this->app_name;

        return $response;

        $postData = [
            'MERCHANTID' => $this->merchant_id,
            'APPID' => $this->app_id,
            'APPNAME' => $this->app_name,
            'TXNID' => $transactionID,
            'TXNDATE' => $transactionDate,
            'TXNCRNCY' => $currency,
            'TXNAMT' => $paid_in_paisa,
            'REFERENCEID' => $REF_ID,
            'REMARKS' => $REMARKS,
            'PARTICULARS' => $PARTICULAR,
            'TOKEN' => $token
        ];
        // dd($postData);

        $ch = curl_init($this->validation_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $response = curl_exec($ch);
        curl_close($ch);

        return $response;
        // dd($privateKey);
    }

    public function transactionSuccessfull(array $data){

        $transaction_id = $data['transaction_id'];
        // Only the student who started the payment may validate it.
        $transaction = Subscriber::where('transaction_id', $transaction_id)
            ->where('student_profile_id', Auth::id())
            ->first();

        if (empty($transaction)) {
            throw new \Exception("invalid transaction ID");
        }

        if ($transaction->payment_status === PaymentStatusEnum::PAYMENT_SUCCESS->value) {
            return (object) [
                'status' => 'SUCCESS',
                'statusDesc' => 'Transaction already processed',
                'referenceId' => $transaction_id,
            ];
        }

        $result = $this->validatePayment($transaction);

        if (($result['status'] ?? null) === 'SUCCESS') {
            $transaction->activate();

            return (object) $result;
        }

        // Anything else stays open: a failed validation call is not a failed payment,
        // and this page or subscriptions:reconcile-payments can check again.
        // Conditional, so it can't undo an activation that happened meanwhile.
        Subscriber::whereKey($transaction->id)
            ->where('payment_status', '!=', PaymentStatusEnum::PAYMENT_SUCCESS->value)
            ->update(['payment_status' => $result === null
                ? PaymentStatusEnum::PAYMENT_PENDING->value
                : PaymentStatusEnum::PAYMENT_ERROR->value]);

        return (object) ($result ?? [
            'status' => 'PENDING',
            'statusDesc' => 'Could not reach ConnectIPS to confirm the payment',
            'referenceId' => $transaction_id,
        ]);
    }

    /**
     * Asks ConnectIPS about a payment. Null means no usable answer, which says
     * nothing about whether the student paid.
     */
    public function validatePayment(Subscriber $transaction): ?array
    {
        if (!file_exists($this->pfxPath)) {
            throw new \Exception("PFX file not found at: {$this->pfxPath}");
        }
        $privateKey = openssl_pkey_get_private(file_get_contents($this->pfxPath), $this->key_file_password);

        $message = "MERCHANTID={$this->merchant_id},APPID={$this->app_id},REFERENCEID={$transaction->transaction_id},TXNAMT={$transaction->paid_in_paisa}";
        $signature = '';
        openssl_sign($message, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        try {
            $response = Http::timeout(20)
                ->withBasicAuth($this->app_id, $this->basic_auth_password)
                ->post($this->validation_url, [
                    'merchantId' => $this->merchant_id,
                    'appId' => $this->app_id,
                    'referenceId' => $transaction->transaction_id,
                    'txnAmt' => $transaction->paid_in_paisa,
                    'token' => base64_encode($signature),
                ]);
        } catch (\Throwable $e) {
            Log::channel('payment')->error('ConnectIPS validation failed', ['transaction_id' => $transaction->transaction_id, 'error' => $e->getMessage()]);
            return null;
        }

        $result = $response->json();
        if ($response->status() !== 200 || !is_array($result)) {
            Log::channel('payment')->error('ConnectIPS validation error', [
                'transaction_id' => $transaction->transaction_id,
                'http_status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }
        Log::channel('payment')->info('ConnectIPS validation', ['transaction_id' => $transaction->transaction_id, 'result' => $result]);

        return $result;
    }
}
