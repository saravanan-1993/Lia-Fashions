<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\PaymentTransaction;
use App\Models\RazorpayOrderItem;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Models\Order;
use App\Models\OrderItem;

class RazorpayController extends Controller
{
    private $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    public function createOrder(Request $request)
    {
        DB::beginTransaction();
        try {
            // Log incoming request data for debugging
            Log::info('Razorpay createOrder request:', [
                'transaction_id' => $request->transaction_id,
                'all_data' => $request->all()
            ]);

            // Validate request data
            $validator = Validator::make($request->all(), [
                'transaction_id' => 'required|integer|min:1',
                'cart_data' => 'required|array',
                'cart_data.items' => 'required|array'
            ]);

            if ($validator->fails()) {
                Log::warning('Validation failed:', [
                    'errors' => $validator->errors()->toArray()
                ]);
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Try to find the transaction with multiple attempts
            $maxAttempts = 3;
            $attempt = 1;
            $transaction = null;

            while ($attempt <= $maxAttempts) {
                $transaction = Transaction::find($request->transaction_id);

                if ($transaction) {
                    break;
                }

                Log::info("Transaction not found on attempt {$attempt}, waiting before retry...");
                sleep(1); // Wait for 1 second before retry
                $attempt++;
            }

            if (!$transaction) {
                Log::error('Transaction not found after all attempts:', [
                    'transaction_id' => $request->transaction_id,
                    'attempts' => $maxAttempts
                ]);
                return response()->json([
                    'status' => 'error',
                    'message' => 'Transaction not found',
                    'errors' => [
                        'transaction_id' => ['The transaction could not be found after multiple attempts.']
                    ]
                ], 404);
            }

            // Log found transaction details
            Log::info('Found transaction:', [
                'id' => $transaction->id,
                'amount' => $transaction->total_amount,
                'status' => $transaction->payment_status
            ]);

            // Calculate amount in paise
            $amount = round($transaction->total_amount * 100);

            // Create Razorpay order
            $orderData = [
                'amount' => $amount,
                'currency' => 'INR',
                'notes' => [
                    'transaction_id' => $transaction->id,
                    'order_number' => $transaction->order_number
                ]
            ];

            $order = $this->paymentService->createRazorpayOrder($orderData);

            // Get coupon ID if a coupon was applied
            $couponId = null;
            if (!empty($request->cart_data['coupon_id'])) {
                $couponId = $request->cart_data['coupon_id'];
            }

            // Create payment transaction record with cart data and coupon info
            $paymentTransaction = PaymentTransaction::create([
                'transaction_id' => $transaction->id,
                'user_id' => auth()->id(),
                'razorpay_order_id' => $order['id'],
                'amount' => $transaction->total_amount,
                'status' => 'pending',
                'metadata' => json_encode([
                    'order_number' => $transaction->order_number,
                    'customer_name' => $transaction->customer_name,
                    'items' => $request->cart_data['items'],
                    'coupon_id' => $couponId
                ])
            ]);

            // Update transaction with payment details
            $transaction->update([
                'payment_transaction_id' => $paymentTransaction->id,
                'transaction_type' => 'Online',
                'payment_method' => 'Razorpay',
                'payment_status' => 'Pending'
            ]);

            DB::commit();

            Log::info('Razorpay order created successfully', [
                'order_id' => $order['id'],
                'transaction_id' => $transaction->id
            ]);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'key' => \App\Models\PaymentGatewaySetting::where('gateway_name', 'razorpay')
                        ->where('is_active', true)
                        ->value('key_id') ?? config('services.razorpay.key'),
                    'order_id' => $order['id'],
                    'amount' => $amount,
                    'currency' => 'INR',
                    'name' => config('app.name', 'Your Store'),
                    'description' => 'Order #' . $transaction->order_number,
                    'prefill' => [
                        'name' => $transaction->customer_name ?? '',
                        'email' => auth()->user()->email ?? '',
                        'contact' => $transaction->customer_phone ?? ''
                    ],
                    'theme' => [
                        'color' => '#2563eb'
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Razorpay order creation failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Payment initialization failed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function verifyPayment(Request $request)
    {
        try {
            // Validate the request
            $validator = Validator::make($request->all(), [
                'razorpay_order_id' => 'required|string',
                'razorpay_payment_id' => 'required|string',
                'razorpay_signature' => 'required|string',
                'transaction_id' => 'required|exists:transactions,id',
                'shipping_details' => 'required|array'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Verify payment signature
            if ($this->paymentService->verifyRazorpayPayment(
                $request->razorpay_payment_id,
                $request->razorpay_order_id,
                $request->razorpay_signature
            )) {
                DB::beginTransaction();
                try {
                    // Get payment transaction and order details
                    $paymentTransaction = PaymentTransaction::where('razorpay_order_id', $request->razorpay_order_id)
                        ->firstOrFail();

                    $transaction = Transaction::findOrFail($request->transaction_id);

                    // Get metadata with cart items and coupon info
                    $metadata = json_decode($paymentTransaction->metadata, true);
                    $cartItems = $metadata['items'] ?? [];
                    $couponId = $metadata['coupon_id'] ?? null;

                    // Update transaction and payment details atomically
                    DB::transaction(function() use ($transaction, $paymentTransaction, $request) {
                        // Update payment transaction
                        $paymentTransaction->updatePaymentDetails(
                            $request->razorpay_payment_id,
                            $request->razorpay_signature
                        );

                        // Update transaction
                        $transaction->update([
                            'payment_status' => 'Paid',
                            'transaction_type' => 'Online',
                            'payment_method' => 'Razorpay'
                        ]);
                    });

                    // Create order record
                    $metadata = json_decode($paymentTransaction->metadata, true);
                    $cartItems = $metadata['items'] ?? [];

                    // Check if Shiprocket is active
                    $shiprocketActive = \App\Models\ShiprocketSetting::where('is_active', true)->exists();

                    // Parse shipping cost, subtotal, and tax from transaction notes JSON
                    $notes = $transaction->notes;
                    $shipping_cost = 0;
                    $subtotal = 0;
                    $tax = 0;
                    if ($notes) {
                        $notesArr = is_array($notes) ? $notes : json_decode($notes, true);
                        if (is_array($notesArr)) {
                            $shipping_cost = $notesArr['shipping_charge'] ?? 0;
                            $subtotal = $notesArr['subtotal'] ?? 0;
                            $tax = $notesArr['tax'] ?? 0;
                        }
                    }

                    $order = Order::create([
                        'user_id' => auth()->id(),
                        'order_number' => $transaction->order_number,
                        'total_amount' => $transaction->total_amount,
                        'shipping_cost' => $shipping_cost,
                        'subtotal' => $subtotal,
                        'tax' => $tax,
                        'status' => 'processing',
                        'payment_id' => $request->razorpay_payment_id,
                        'payment_status' => 'paid',
                        'order_type' => $shiprocketActive ? 'shiprocket' : 'manual',
                        'notes' => $request->shipping_details['notes'] ?? null,
                        'shipping_address' => json_encode($request->shipping_details),
                        'phone' => $request->shipping_details['phone'],
                        'email' => $request->shipping_details['email']
                    ]);

                    // Process each cart item within the transaction
                    foreach ($cartItems as $item) {
                        // Create order item
                        OrderItem::create([
                            'order_id' => $order->id,
                            'product_id' => $item['product_id'],
                            'quantity' => $item['quantity'],
                            'price' => $item['price'],
                            'size' => $item['size'] ?? null,
                            'color' => $item['color'] ?? null
                        ]);

                        // Update product stock
                        $this->updateProductStock($item['product_id'], $item['quantity'], $item['size'] ?? null);
                    }

                    // Store each cart item as a RazorpayOrderItem
                    foreach ($cartItems as $item) {
                        RazorpayOrderItem::create([
                            'payment_transaction_id' => $paymentTransaction->id,
                            'product_id' => $item['product_id'],
                            'product_name' => $item['name'],
                            'quantity' => $item['quantity'],
                            'unit_price' => $item['price'],
                            'total_price' => $item['quantity'] * $item['price'],
                            'color' => $item['color'] ?? null,
                            'size' => $item['size'] ?? null,
                            'metadata' => [
                                'tax_percentage' => $item['tax_percentage'] ?? 0,
                                'tax_amount' => $item['tax_amount'] ?? 0
                            ]
                        ]);
                    }

                    // Handle coupon usage if a coupon was applied
                    if ($couponId) {
                        DB::transaction(function() use ($couponId) {
                            $coupon = \App\Models\Coupon::lockForUpdate()->findOrFail($couponId);
                            $coupon->increment('usage_count');
                            $coupon->users()->attach(auth()->id());
                        });
                    }

                    // Add Shiprocket integration if active
                    try {
                        if ($shiprocketActive) {
                            $shiprocketService = new \App\Services\ShiprocketOrderService();

                            // Format shipping details
                            $formattedShippingDetails = [
                                'name' => $request->shipping_details['name'] ?? $transaction->customer_name,
                                'email' => $request->shipping_details['email'] ?? auth()->user()->email,
                                'phone' => $request->shipping_details['phone'] ?? $transaction->customer_phone,
                                'address' => $request->shipping_details['address'],
                                'city' => $request->shipping_details['city'],
                                'state' => $request->shipping_details['state'],
                                'country' => $request->shipping_details['country'] ?? 'India',
                                'pin_code' => $request->shipping_details['pin_code'],
                                'order_items' => array_map(function($item) {
                                    return [
                                        'name' => $item['name'] ?? $item['product_name'] ?? '',
                                        'sku' => (string)($item['product_id'] ?? ''),
                                        'units' => (int)($item['quantity'] ?? 1),
                                        'selling_price' => (string)($item['price'] ?? 0),
                                        'weight' => '0.5',
                                        'weight_unit' => 'kg'
                                    ];
                                }, $cartItems),
                                'payment_method' => 'prepaid',
                                'sub_total' => $transaction->total_amount,
                                'order_id' => $transaction->id,
                                'order_date' => now()->format('Y-m-d H:i'),
                            ];

                            // Create Shiprocket order
                            $shippingResult = $shiprocketService->createOrder(
                                $formattedShippingDetails,
                                $transaction->id
                            );

                            // Update transaction with shipping details
                            $transaction->update([
                                'shipping_status' => $shippingResult['status'],
                                'shipment_id' => $shippingResult['shipment_id'] ?? null,
                                'shipping_details' => json_encode([
                                    'data' => $shippingResult['data'] ?? null,
                                    'error' => $shippingResult['message'] ?? null,
                                    'shipping_provider' => 'shiprocket',
                                    'created_at' => now()
                                ])
                            ]);
                        }
                    } catch (\Exception $e) {
                        // Log Shiprocket error but don't fail the transaction
                        Log::error('Shiprocket order creation failed', [
                            'error' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                            'transaction_id' => $transaction->id
                        ]);

                        $shippingResult = [
                            'status' => 'error',
                            'message' => 'Shipping creation failed: ' . $e->getMessage()
                        ];

                        // Update transaction with error details
                        $transaction->update([
                            'shipping_status' => 'error',
                            'shipping_details' => json_encode([
                                'error' => $e->getMessage(),
                                'shipping_provider' => 'shiprocket',
                                'created_at' => now()
                            ])
                        ]);
                    }

                    DB::commit();

                    return response()->json([
                        'status' => 'success',
                        'message' => 'Payment verified successfully',
                        'data' => [
                            'shipping_status' => $shippingResult['status'] ?? 'error',
                            'shipping_error' => ($shippingResult['status'] ?? '') === 'error' ?
                                    ($shippingResult['message'] ?? 'Shipping creation failed') : null
                        ]
                    ]);

                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::error('Failed to update payment status: ' . $e->getMessage());
                    throw $e;
                }
            }

            throw new \Exception('Payment signature verification failed');
        } catch (\Exception $e) {
            if (isset($transaction)) {
                DB::rollBack();
            }
            Log::error('Payment verification failed: ' . $e->getMessage());
            Log::error($e->getTraceAsString());

            return response()->json([
                'status' => 'error',
                'message' => 'Payment verification failed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function getRazorpayOrderItems($transactionId)
    {
        try {
            $paymentTransaction = PaymentTransaction::where('transaction_id', $transactionId)
                ->firstOrFail();

            // Get items from metadata
            $metadata = json_decode($paymentTransaction->metadata, true);
            $items = $metadata['items'] ?? [];

            // Format items with size and color
            $formattedItems = array_map(function($item) {
                return [
                    'product_id' => $item['product_id'] ?? null,
                    'size' => $item['size'] ?? null,
                    'color' => $item['color'] ?? null,
                    'quantity' => $item['quantity'] ?? 1,
                    'price' => $item['price'] ?? 0,
                    'name' => $item['name'] ?? $item['product_name'] ?? '',
                    'tax_percentage' => $item['tax_percentage'] ?? 0,
                    'tax_amount' => $item['tax_amount'] ?? 0
                ];
            }, $items);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'items' => $formattedItems
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch Razorpay order items: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch order items'
            ], 500);
        }
    }

    private function updateProductStock($productId, $quantity, $selectedSize = null)
    {
        try {
            $product = \App\Models\Product::findOrFail($productId);

            if (!$product) {
                Log::error("Stock update failed: Product #$productId not found");
                return;
            }

            $sizes = is_array($product->sizes) ? $product->sizes : json_decode($product->sizes, true);

            if (empty($sizes)) {
                Log::error("Stock update failed: Product #$productId has no sizes configuration");
                return;
            }

            if ($selectedSize) {
                // Update stock for specific size
                foreach ($sizes as &$size) {
                    if ($size['size'] === $selectedSize) {
                        $currentStock = (int)($size['stock'] ?? 0);
                        if ($currentStock < $quantity) {
                            throw new \Exception("Insufficient stock for Product #$productId size $selectedSize");
                        }
                        $size['stock'] = $currentStock - $quantity;
                        break;
                    }
                }
            } else {
                // If no size specified, reduce from the first available size with enough stock
                $quantityToReduce = $quantity;
                foreach ($sizes as &$size) {
                    $currentStock = (int)($size['stock'] ?? 0);
                    if ($currentStock > 0) {
                        $reduceAmount = min($currentStock, $quantityToReduce);
                        $size['stock'] = $currentStock - $reduceAmount;
                        $quantityToReduce -= $reduceAmount;

                        if ($quantityToReduce <= 0) break;
                    }
                }

                if ($quantityToReduce > 0) {
                    throw new \Exception("Insufficient total stock for Product #$productId");
                }
            }

            $product->sizes = json_encode($sizes);
            $product->save();

            Log::info("Stock updated successfully for Product #$productId", [
                'quantity_reduced' => $quantity,
                'size' => $selectedSize ?? 'any',
                'updated_sizes' => $sizes
            ]);

        } catch (\Exception $e) {
            Log::error("Error updating stock for Product #$productId: " . $e->getMessage());
            throw $e;
        }
    }
}
