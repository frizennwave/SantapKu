<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Traits\HasCloudinaryUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ItemController extends Controller
{
    use HasCloudinaryUpload;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Item::with('category:id,name,type');

        if (! $request->user()->isAdmin()) {
            $query->where('is_available', true);
        } elseif ($request->filled('available')) {
            $query->where('is_available', $request->boolean('available'));
        }

        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.$request->query('search').'%');
        }
        if ($request->filled('category')) {
            $query->where('category_id', $request->query('category'));
        }
        if ($request->boolean('in_stock')) {
            $query->where('stock', '>', 0);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        return response()->json([
            'message' => 'Item berhasil didapatkan',
            'data' => $query->orderBy('name')->paginate($perPage),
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
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'is_available' => 'sometimes|boolean',
            'image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($request->hasFile('image')) {
            $data['image'] = $this->uploadImage($request->file('image'));
            // $data['image'] = $request->file('image')->store('items', 'public');
        }

        $item = Item::create($data);

        return response()->json([
            'message' => 'Item baru berhasil ditambahkan',
            'data' => $item->load('category:id,name,type'),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Item $item): JsonResponse
    {
        if (! $item->is_available && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Menu tidak ditemukan'], 404);
        }

        return response()->json([
            'message' => 'Detail item berhasil didapatkan',
            'data' => $item->load('category:id,name,type'),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Item $item)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate([
            'category_id' => 'sometimes|required|exists:categories,id',
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'sometimes|required|numeric|min:0',
            'stock' => 'sometimes|required|integer|min:0',
            'is_available' => 'sometimes|boolean',
            'image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($request->hasFile('image')) {
            if ($item->image) {
                $this->deleteImage($item->image);
                // Storage::disk('public')->delete($item->image);
            }

            $data['image'] = $this->uploadImage($request->file('image'));
            // $data['image'] = $request->file('image')->store('items', 'public');
        } else {
            unset($data['image']);
        }

        $item->update($data);

        return response()->json([
            'message' => 'Item berhasil diperbarui',
            'data' => $item->load('category:id,name,type'),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Item $item): JsonResponse
    {
        if ($item->transactionDetails()->exists()) {
            $item->update(['is_available' => false]);

            return response()->json([
                'message' => 'Menu sudah pernah dipesan, sehingga dinonaktifkan',
                'data' => $item,
            ]);
        }

        if ($item->image) {
            $this->deleteImage($item->image);
            // Storage::disk('public')->delete($item->image);
        }

        $item->delete();

        return response()->json([
            'message' => 'Item berhasil dihapus',
        ]);
    }
}
