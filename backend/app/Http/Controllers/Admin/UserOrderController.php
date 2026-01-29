<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class UserOrderController extends Controller
{
    public function userOrders($id)
    {
        $orders = Order::where('user_id', $id)->orderBy('created_at', 'desc')->get();
        return response()->json(['orders' => $orders]);
    }
    public function userOrderStats($id)
    {
        $orders = \App\Models\Order::where('user_id', $id);

        $totalOrder = $orders->count();
        $completedOrder = $orders->where('status', 'Delivered')->count();
        $canceled = $orders->where('status', 'Cancelled')->count();
        $totalSpent = $orders->where('status', 'Delivered')->sum('total_amount');

        return response()->json([
            'totalOrder' => $totalOrder,
            'completedOrder' => $completedOrder,
            'canceled' => $canceled,
            'totalSpent' => $totalSpent,
        ]);
    }
}
