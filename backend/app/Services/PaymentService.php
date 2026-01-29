<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\PaymentTransaction;
use Razorpay\Api\Api;
use Exception;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    private $razorpay;

    public function __construct()
    {
        // Log all Razorpay settings for debugging
        $allSettings = \App\Models\PaymentGatewaySetting::where('gateway_name', 'razorpay')->get();
        
        \Illuminate\Support\Facades\Log::info('All Razorpay settings:', [
            'total_settings' => $allSettings->count(),
            'settings' => $allSettings->map(function($setting) {
                return [
                    'id' => $setting->id,
                    'is_active' => $setting->is_active,
                    'is_sandbox' => $setting->is_sandbox,
                    'has_key_id' => !empty($setting->key_id),
                    'has_key_secret' => !empty($setting->key_secret)
                ];
            })
        ]);

        // Get active Razorpay settings from database
        $settings = \App\Models\PaymentGatewaySetting::where('gateway_name', 'razorpay')
            ->where('is_active', true)
            ->first();

        if (!$settings) {
            // Try to find any Razorpay setting and activate it
            $anySetting = \App\Models\PaymentGatewaySetting::where('gateway_name', 'razorpay')->first();
            if ($anySetting) {
                $anySetting->update(['is_active' => true]);
                $settings = $anySetting;
                \Illuminate\Support\Facades\Log::info('Activated existing Razorpay setting:', [
                    'setting_id' => $anySetting->id
                ]);
            } else {
                throw new \Exception('No active Razorpay settings found. Please configure Razorpay in the admin panel.');
            }
        }

        // Validate key format
        if (!$settings->validateRazorpayKeys()) {
            $mode = $settings->is_sandbox ? 'test' : 'live';
            throw new \Exception("Invalid Razorpay key format. Please ensure you're using the correct {$mode} mode credentials.");
        }

        $this->razorpay = new Api($settings->key_id, $settings->key_secret);
    }

    public function createPaymentOrder(Transaction $transaction)
    {
        try {
            $order = $this->razorpay->order->create([
                'amount' => $transaction->total_amount * 100, // Convert to paisa
                'currency' => 'INR',
                'receipt' => 'order_' . $transaction->id,
                'payment_capture' => 1
            ]);

            return PaymentTransaction::create([
                'order_id' => $transaction->id,
                'razorpay_order_id' => $order->id,
                'amount' => $transaction->total_amount,
                'status' => 'created'
            ]);
        } catch (Exception $e) {
            throw new Exception('Failed to create payment order: ' . $e->getMessage());
        }
    }

    public function createRazorpayOrder(array $orderData)
    {
        try {
            Log::info('Creating Razorpay order with data:', $orderData);

            // Validate the minimum required fields
            if (!isset($orderData['amount']) || !is_numeric($orderData['amount'])) {
                throw new Exception('Invalid amount provided');
            }

            $order = $this->razorpay->order->create([
                'amount' => (int)$orderData['amount'], // Amount should already be in paise
                'currency' => $orderData['currency'] ?? 'INR',
                'notes' => $orderData['notes'] ?? [],
                'receipt' => 'receipt_' . time(),
                'payment_capture' => 1
            ]);

            Log::info('Razorpay order created successfully:', [
                'order_id' => $order->id,
                'amount' => $order->amount,
                'currency' => $order->currency
            ]);

            return [
                'id' => $order->id,
                'amount' => $order->amount,
                'currency' => $order->currency,
                'status' => $order->status
            ];
        } catch (Exception $e) {
            Log::error('Failed to create Razorpay order: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
            throw new Exception('Failed to create Razorpay order: ' . $e->getMessage());
        }
    }

    public function verifyPaymentSignature($attributes)
    {
        try {
            $this->razorpay->utility->verifyPaymentSignature($attributes);
            return true;
        } catch (Exception $e) {
            throw new Exception('Payment signature verification failed: ' . $e->getMessage());
        }
    }

    public function verifyRazorpayPayment($paymentId, $orderId, $signature)
    {
        try {
            $attributes = [
                'razorpay_payment_id' => $paymentId,
                'razorpay_order_id' => $orderId,
                'razorpay_signature' => $signature
            ];

            Log::info('Verifying Razorpay payment:', $attributes);

            $this->razorpay->utility->verifyPaymentSignature($attributes);
            
            Log::info('Payment verification successful');
            return true;
        } catch (Exception $e) {
            Log::error('Payment verification failed: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
            throw new Exception('Payment signature verification failed: ' . $e->getMessage());
        }
    }

    public function getPaymentOrder($orderId)
    {
        try {
            return $this->razorpay->order->fetch($orderId);
        } catch (Exception $e) {
            Log::error('Failed to fetch payment order: ' . $e->getMessage());
            throw new Exception('Failed to fetch payment order: ' . $e->getMessage());
        }
    }
}
