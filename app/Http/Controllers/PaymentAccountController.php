<?php

namespace App\Http\Controllers;

use App\Models\PaymentAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PaymentAccountController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $query = PaymentAccount::query();

        if (! $request->user()->isAdmin()) {
            $query->where('is_active', true);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        return response()->json([
            'message' => 'Data akun pembayaran berhasil didapatkan',
            'data' => $query->orderBy('type')->orderBy('name')->get(),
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
            'type' => ['required', Rule::in(['transfer', 'qris'])],
            'name' => 'required|string|max:100',
            'account_number' => ['required_if:type,transfer', 'nullable', 'string', 'max:50', 'regex:/^[0-9\s-]+$/'],
            'account_holder' => 'required_if:type,transfer|nullable|string|max:100',
            'qris_image' => 'required_if:type,qris|nullable|image|mimes:jpg,jpeg,png|max:2048',
            'is_active' => 'sometimes|boolean',
        ]);

        if ($data['type'] === 'qris') {
            $data['account_number'] = null;
            $data['account_holder'] = null;
            $data['qris_image'] = $request->file('qris_image')->store('qris', 'public');
        } else {
            unset($data['qris_image']);
        }

        return response()->json([
            'message' => 'Akun pembayaran berhasil ditambahkan',
            'data' => PaymentAccount::create($data),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(PaymentAccount $paymentAccount)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PaymentAccount $paymentAccount)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PaymentAccount $paymentAccount): JsonResponse
    {
        $rules = [
            'name' => 'sometimes|required|string|max:100',
            'is_active' => 'sometimes|boolean',
        ];

        if ($paymentAccount->type === 'transfer') {
            $rules['account_number'] = ['sometimes', 'required', 'string', 'max:50', 'regex:/^[0-9\s-]+$/'];
            $rules['account_holder'] = 'sometimes|required|string|max:100';
        } else {
            $rules['qris_image'] = 'nullable|image|mimes:jpg,jpeg,png|max:2048';
        }

        $data = $request->validate($rules);

        if ($request->hasFile('qris_image')) {
            if ($paymentAccount->qris_image) {
                Storage::disk('public')->delete($paymentAccount->qris_image);
            }
            $data['qris_image'] = $request->file('qris_image')->store('qris', 'public');
        } else {
            unset($data['qris_image']);
        }

        $paymentAccount->update($data);

        return response()->json([
            'message' => 'Akun pembayaran berhasil diperbarui',
            'data' => $paymentAccount->fresh(),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PaymentAccount $paymentAccount): JsonResponse
    {
        if ($paymentAccount->qris_image) {
            Storage::disk('public')->delete($paymentAccount->qris_image);
        }

        $paymentAccount->delete();

        return response()->json(['message' => 'Akun pembayaran berhasil dihapus']);
    }

    public function download(Request $request, PaymentAccount $paymentAccount): Response
    {
        $tersedia = $paymentAccount->type === 'qris'
            && $paymentAccount->qris_image
            && ($paymentAccount->is_active || $request->user()->isAdmin())
            && Storage::disk('public')->exists($paymentAccount->qris_image);

        if (!$tersedia) {
            return response()->json(['message' => 'QRIS tidak ditemukan'], 404);
        }

        $ext = pathinfo($paymentAccount->qris_image, PATHINFO_EXTENSION);
        $namaFile = 'qris-' . Str::slug($paymentAccount->name) . '.' . $ext;

        return Storage::disk('public')->download($paymentAccount->qris_image, $namaFile);
    }
}
