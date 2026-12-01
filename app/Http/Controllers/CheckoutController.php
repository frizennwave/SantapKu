<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Item;
use App\Models\PaymentAccount;
use App\Models\Transaction;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
    public function store(Request $request, NotificationService $notifier)
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(['tunai', 'transfer', 'qris'])],
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();

        if (in_array($data['payment_method'], ['transfer', 'qris'], true) && ! PaymentAccount::where('type', $data['payment_method'])->where('is_active', true)->exists()) {
            return response()->json(['message' => 'Metode pembayaran ini belum tersedia'], 422);
        }

        $result = DB::transaction(function () use ($data, $user, $notifier) {
            $cart = CartItem::where('user_id', $user->id)->orderBy('item_id')->get();

            if ($cart->isEmpty()) {
                return ['error' => 'Keranjang kosong', 'status' => 422];
            }

            $items = Item::whereIn('id', $cart->pluck('item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $problems = [];
            foreach ($cart as $c) {
                $item = $items[$c->item_id];
                if (! $item->is_available || $item->stock < $c->quantity) {
                    $problems[] = "{$item->name} (tersisa ".($item->is_available ? $item->stock : 0).')';
                }
            }
            if ($problems) {
                return ['error' => 'Stok tidak mencukupi: '.implode(', ', $problems), 'status' => 422];
            }

            $total = $cart->sum(fn ($c) => $items[$c->item_id]->price * $c->quantity);

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'order_code' => $this->nextOrderCode(),
                'total_price' => $total,
                'order_status' => 'pending',
                'payment_method' => $data['payment_method'],
                'payment_status' => 'belum_bayar',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($cart as $c) {
                $price = $items[$c->item_id]->price;
                $transaction->details()->create([
                    'item_id' => $c->item_id,
                    'quantity' => $c->quantity,
                    'unit_price' => $price,
                    'subtotal' => $price * $c->quantity,
                    'item_note' => $c->item_note,
                ]);
            }

            CartItem::where('user_id', $user->id)->delete();

            $notifier->toAdmins(
                'Pesanan baru',
                "Pesanan {$transaction->order_code} dari {$user->name} menunggu keputusan.",
                $transaction->id
            );

            return ['transaction' => $transaction];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        $t = $result['transaction'];

        return response()->json([
            'message' => 'Pesanan berhasil dibuat',
            'data' => [
                'id' => $t->id,
                'order_code' => $t->order_code,
                'order_status' => $t->order_status,
                'payment_status' => $t->payment_status,
                'total_price' => $t->total_price,
            ],
        ], 201);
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

    private function nextOrderCode(): string
    {
        $prefix = 'SK-'.now()->format('Ymd').'-';

        $last = Transaction::where('order_code', 'like', $prefix.'%')
            ->lockForUpdate()->orderByDesc('order_code')->value('order_code');

        $seq = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }
}
