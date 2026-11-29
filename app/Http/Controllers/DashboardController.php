<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Item;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    private const LOW_STOCK = 5;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $data = [
                'orders_today' => Transaction::whereDate('created_at', today())->count(),
                'orders_pending' => Transaction::where('order_status', 'pending')->count(),
                'low_stock' => Item::where('is_available', true)->where('stock', '<=', self::LOW_STOCK)->count(),
                'revenue_today' => (float) Transaction::where('payment_status', 'lunas')
                    ->whereNotIn('order_status', ['ditolak', 'dibatalkan'])
                    ->whereDate('created_at', today())->sum('total_price'),
                'revenue_total' => (float) Transaction::where('payment_status', 'lunas')
                    ->whereNotIn('order_status', ['ditolak', 'dibatalkan'])->sum('total_price'),
                'latest_orders' => Transaction::with('user:id,name')->latest()->limit(5)->get(),
            ];
        } else {
            $data = [
                'categories' => Category::orderBy('name')->get(),
                'popular_items' => Item::where('is_available', true)
                    ->withSum('transactionDetails as sold', 'quantity')
                    ->orderByDesc('sold')->limit(6)->get(),
                'latest_items' => Item::where('is_available', true)->latest()->limit(6)->get(),
                'active_orders' => Transaction::where('user_id', $user->id)
                    ->whereNotIn('order_status', Transaction::CLOSED_STATUS)
                    ->latest()->limit(5)->get(),
            ];
        }

        return response()->json([
            'message' => 'Data dashboard berhasil didapatkan',
            'data' => $data,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
