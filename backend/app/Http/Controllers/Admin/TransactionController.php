<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\PosCustomer;
use App\Models\PosOrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    /**
     * Display a listing of the transactions.
     */
    public function index(Request $request)
    {
        try {
            $query = Transaction::query();

            // Apply filters
            if ($request->has('transaction_type')) {
                $query->where('transaction_type', $request->transaction_type);
            }

            if ($request->has('payment_status')) {
                $query->where('payment_status', $request->payment_status);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('invoice_number', 'like', "%$search%")
                      ->orWhere('order_number', 'like', "%$search%")
                      ->orWhere('customer_name', 'like', "%$search%")
                      ->orWhere('customer_phone', 'like', "%$search%");
                });
            }

            if ($request->has('date_from') && $request->has('date_to')) {
                $query->whereBetween('transaction_date', [$request->date_from, $request->date_to]);
            } else if ($request->has('date_from')) {
                $query->where('transaction_date', '>=', $request->date_from);
            } else if ($request->has('date_to')) {
                $query->where('transaction_date', '<=', $request->date_to);
            }

            // Sorting
            $sortField = $request->input('sort_field', 'transaction_date');
            $sortDirection = $request->input('sort_direction', 'desc');
            $query->orderBy($sortField, $sortDirection);

            $transactions = $query->paginate($request->input('per_page', 10));

            return response()->json([
                'status' => 'success',
                'data' => $transactions
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve transactions: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created transaction.
     */
    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'invoice_number' => 'required|string',
                'order_number' => 'required|string',
                'transaction_type' => 'required|in:POS,Online',
                'payment_method' => 'required|string',
                'payment_status' => 'required|in:Paid,Pending,Failed',
                'subtotal_amount' => 'required|numeric|min:0',
                'tax_amount' => 'required|numeric|min:0',
                'total_amount' => 'required|numeric|min:0',
                'transaction_date' => 'required|date',
                'pos_customer_id' => 'nullable|exists:pos_customers,id',
                'customer_name' => 'nullable|string|max:255',
                'customer_phone' => 'nullable|string|max:20',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $transaction = Transaction::create($request->all());

            return response()->json([
                'status' => 'success',
                'message' => 'Transaction created successfully',
                'data' => $transaction
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to create transaction: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified transaction with items.
     */
    public function show($id)
    {
        try {
            $transaction = Transaction::findOrFail($id);

            // Get order items for this specific transaction with all necessary fields
            $orderItems = PosOrderItem::where('transaction_id', $id)
                ->select([
                    'id',
                    'product_id',
                    'product_name',
                    'quantity',
                    'price',
                    'tax_percentage',
                    'tax_amount',
                    'subtotal',
                    'created_at'
                ])
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => [
                    'transaction' => $transaction,
                    'items' => $orderItems
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve transaction: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the transaction status.
     */
    public function updateStatus(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'payment_status' => 'required|in:Paid,Pending,Failed',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $transaction = Transaction::findOrFail($id);
            $transaction->payment_status = $request->payment_status;
            $transaction->save();

            return response()->json([
                'status' => 'success',
                'message' => 'Transaction status updated successfully',
                'data' => $transaction
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update transaction status: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get transaction statistics.
     */
    public function getStatistics()
    {
        try {
            $totalTransactions = Transaction::count();
            $totalAmount = Transaction::sum('total_amount');
            $posTransactions = Transaction::where('transaction_type', 'POS')->count();
            $onlineTransactions = Transaction::where('transaction_type', 'Online')->count();

            $recentTransactions = Transaction::orderBy('transaction_date', 'desc')
                ->take(5)
                ->get();

            $monthlyStats = Transaction::selectRaw('MONTH(transaction_date) as month, SUM(total_amount) as total')
                ->whereYear('transaction_date', date('Y'))
                ->groupBy('month')
                ->orderBy('month')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => [
                    'total_transactions' => $totalTransactions,
                    'total_amount' => $totalAmount,
                    'pos_transactions' => $posTransactions,
                    'online_transactions' => $onlineTransactions,
                    'recent_transactions' => $recentTransactions,
                    'monthly_stats' => $monthlyStats
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve transaction statistics: ' . $e->getMessage()
            ], 500);
        }
    }
}
