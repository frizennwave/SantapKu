<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Keranjang berhasil didapatkan',
            'data' => $this->payload($request->user()->id),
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
        $data = $request->validate([
            'item_id' => 'required|exists:items,id',
            'quantity' => 'required|integer|min:1',
            'item_note' => 'nullable|string|max:255',
        ]);

        $item = Item::findOrFail($data['item_id']);
        $userId = $request->user()->id;

        if (! $item->is_available) {
            return response()->json(['message' => 'Menu tidak tersedia'], 422);
        }

        $cartItem = CartItem::where('user_id', $userId)->where('item_id', $item->id)->first();
        $newQty = ($cartItem?->quantity ?? 0) + $data['quantity'];

        if ($newQty > $item->stock) {
            return response()->json(['message' => "Jumlah melebihi stok {$item->name} (tersisa {$item->stock})"], 422);
        }

        if ($cartItem) {
            $cartItem->update([
                'quantity' => $newQty,
                'item_note' => $data['item_note'] ?? $cartItem->item_note,
            ]);
        } else {
            CartItem::create([
                'user_id' => $userId,
                'item_id' => $item->id,
                'quantity' => $newQty,
                'item_note' => $data['item_note'] ?? null,
            ]);
        }

        return response()->json([
            'message' => 'Ditambahkan ke keranjang',
            'data' => $this->payload($userId),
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
        $data = $request->validate([
            'quantity' => 'required|integer|min:0',
            'item_note' => 'nullable|string|max:255',
        ]);

        $userId = $request->user()->id;
        $cartItem = CartItem::with('item')->where('user_id', $userId)->findOrFail($id);

        if ((int) $data['quantity'] === 0) {
            $cartItem->delete();
        } else {
            if (! $cartItem->item->is_available || $data['quantity'] > $cartItem->item->stock) {
                return response()->json(['message' => 'Menu tidak tersedia atau jumlah melebihi stok'], 422);
            }
            $cartItem->update([
                'quantity' => $data['quantity'],
                'item_note' => array_key_exists('item_note', $data) ? $data['item_note'] : $cartItem->item_note,
            ]);
        }

        return response()->json([
            'message' => 'Keranjang berhasil diperbarui',
            'data' => $this->payload($userId),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $userId = $request->user()->id;
        CartItem::where('user_id', $userId)->findOrFail($id)->delete();

        return response()->json([
            'message' => 'Item dihapus dari keranjang',
            'data' => $this->payload($userId),
        ]);
    }

    private function payload(int $userId): array
    {
        $items = CartItem::with('item:id,name,price,stock,image,is_available')
            ->where('user_id', $userId)->orderBy('id')->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'item_id' => $c->item_id,
                'name' => $c->item->name,
                'image_url' => $c->item->image_url,
                'price' => $c->item->price,
                'stock' => $c->item->stock,
                'is_available' => $c->item->is_available,
                'quantity' => $c->quantity,
                'item_note' => $c->item_note,
                'subtotal' => $c->item->price * $c->quantity,
            ]);

        return [
            'items' => $items,
            'total_items' => $items->sum('quantity'),
            'total' => $items->sum('subtotal'),
        ];
    }
}
