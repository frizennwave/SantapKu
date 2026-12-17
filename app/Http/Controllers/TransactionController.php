<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Transaction;
use App\Services\NotificationService;
use App\Traits\HasCloudinaryUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class TransactionController extends Controller
{
    use HasCloudinaryUpload;

    private const PROOF_DISK = 'local';

    private const VERIFIABLE_ORDER_STATUS = ['diterima', 'diproses', 'siap_diambil', 'selesai'];

    public function __construct(private NotificationService $notifier)
    {
        //
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Transaction::with(['details.item:id,name,image', 'user:id,name']);

        if (! $user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('order_status', $request->query('status'));
        }

        if ($request->filled('search')) {
            $s = $request->query('search');
            $query->where(function ($q) use ($s, $user) {
                $q->where('order_code', 'like', "%{$s}%");

                if ($user->isAdmin()) {
                    $q->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%"));
                }
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        return response()->json([
            'message' => 'Data transaksi berhasil didapatkan',
            'data' => $query->latest()->paginate($perPage),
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
    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        if ($deny = $this->denyIfNotOwner($request, $transaction)) {
            return $deny;
        }

        return response()->json([
            'message' => 'Transaksi berhasil didapatkan',
            'data' => $transaction->load(['details.item:id,name,image', 'user:id,name,email,phone']),
        ]);
    }

    public function cancel(Request $request, Transaction $transaction): JsonResponse
    {
        if ($transaction->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Pesanan tidak ditemukan'], 404);
        }

        $error = DB::transaction(function () use ($transaction) {
            $t = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if ($t->order_status !== 'pending') {
                return 'Hanya pesanan berstatus pending yang dapat dibatalkan';
            }

            $t->update(['order_status' => 'dibatalkan']);

            $this->notifier->toUser(
                $t->user_id,
                'Pesanan dibatalkan',
                "Pesanan {$t->order_code} telah Anda batalkan.",
                $t->id
            );

            return null;
        });

        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        return response()->json([
            'message' => 'Pesanan dibatalkan',
            'data' => $transaction->fresh(),
        ]);
    }

    public function paymentProof(Request $request, Transaction $transaction): JsonResponse
    {
        if ($transaction->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Pesanan tidak ditemukan'], 404);
        }

        if (! in_array($transaction->payment_method, ['transfer', 'qris'], true)) {
            return response()->json(['message' => 'Bukti pembayaran hanya untuk metode transfer atau QRIS'], 422);
        }

        $request->validate(['payment_proof' => 'required|image|mimes:jpg,jpeg,png|max:2048']);

        $newPath = $this->uploadImage($request->file('payment_proof'), 'laravel-api/payment-proofs');
        // $newPath = $request->file('payment_proof')->store('payment-proofs', self::PROOF_DISK);
        $oldPath = null;

        $error = DB::transaction(function () use ($transaction, $newPath, &$oldPath) {
            $t = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if (in_array($t->order_status, ['ditolak', 'dibatalkan'], true) || $t->payment_status === 'lunas') {
                return 'Bukti pembayaran tidak dapat diunggah untuk pesanan ini';
            }

            $oldPath = $t->payment_proof;
            $t->update([
                'payment_proof' => $newPath,
                'payment_status' => 'menunggu_verifikasi',
            ]);

            $this->notifier->toAdmins(
                'Bukti pembayaran diunggah',
                "Pesanan {$t->order_code} menunggu verifikasi pembayaran.",
                $t->id
            );

            return null;
        });

        if ($error) {
            $this->deleteImage($newPath);

            return response()->json(['message' => $error], 422);
        }

        if ($oldPath) {
            $this->deleteImage($oldPath);
        }

        return response()->json([
            'message' => 'Bukti pembayaran terkirim',
            'data' => $transaction->fresh(),
        ]);
    }

    public function paymentProofFile(Request $request, Transaction $transaction): Response
    {
        if ($deny = $this->denyIfNotOwner($request, $transaction)) {
            return $deny;
        }

        $path = $transaction->payment_proof;

        if (! $path) {
            return response()->json(['message' => 'Bukti pembayaran belum ada'], 404);
        }

        // Bukti disimpan di Cloudinary; API meneruskan isinya hanya ke pemilik pesanan dan admin.
        if (str_starts_with($path, 'http')) {
            $file = Http::timeout(20)->get($path);

            if (! $file->successful()) {
                return response()->json(['message' => 'Bukti pembayaran belum ada'], 404);
            }

            return response($file->body(), 200, [
                'Content-Type' => $file->header('Content-Type') ?: 'image/jpeg',
            ]);
        }

        if (! Storage::disk(self::PROOF_DISK)->exists($path)) {
            return response()->json(['message' => 'Bukti pembayaran belum ada'], 404);
        }

        return Storage::disk(self::PROOF_DISK)->response($path);
    }

    public function updateStatus(Request $request, Transaction $transaction): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['diterima', 'ditolak', 'diproses', 'siap_diambil', 'selesai'])],
            'reject_reason' => 'required_if:status,ditolak|nullable|string|max:255',
        ]);

        $new = $data['status'];

        $error = DB::transaction(function () use ($transaction, $new, $data) {
            $t = Transaction::lockForUpdate()->findOrFail($transaction->id);

            $allowed = Transaction::NEXT_STATUS[$t->order_status] ?? [];

            if (! in_array($new, $allowed, true)) {
                return "Perubahan status dari {$t->order_status} ke {$new} tidak diperbolehkan";
            }

            if ($new === 'diterima') {
                $details = $t->details()->orderBy('item_id')->get();
                $items = Item::whereIn('id', $details->pluck('item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $short = [];
                foreach ($details as $d) {
                    if ($items[$d->item_id]->stock < $d->quantity) {
                        $short[] = $items[$d->item_id]->name.' (tersisa '.$items[$d->item_id]->stock.')';
                    }
                }

                if ($short) {
                    return 'Stok tidak mencukupi untuk menerima pesanan: '.implode(', ', $short);
                }

                foreach ($details as $d) {
                    $items[$d->item_id]->decrement('stock', $d->quantity);
                }
            }

            $t->order_status = $new;
            if ($new === 'ditolak') {
                $t->reject_reason = $data['reject_reason'];
            }

            $t->save();

            [$title, $message] = $this->statusMessage($t, $new);
            $this->notifier->toUser($t->user_id, $title, $message, $t->id);

            return null;
        });

        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        return response()->json([
            'message' => 'Status berhasil diperbarui',
            'data' => $transaction->fresh()->load('details.item:id,name,image'),
        ]);
    }

    public function updatePayment(Request $request, Transaction $transaction): JsonResponse
    {
        $request->validate(['payment_status' => ['required', Rule::in(['lunas'])]]);

        $error = DB::transaction(function () use ($transaction) {
            $t = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if (! in_array($t->order_status, self::VERIFIABLE_ORDER_STATUS, true)) {
                return 'Pembayaran hanya dapat diverifikasi setelah pesanan diterima';
            }

            if ($t->payment_status === 'lunas') {
                return 'Pembayaran sudah lunas';
            }

            if (in_array($t->payment_method, ['transfer', 'qris'], true) && $t->payment_status !== 'menunggu_verifikasi') {
                return 'Bukti pembayaran belum diunggah';
            }

            $t->update(['payment_status' => 'lunas']);

            $this->notifier->toUser(
                $t->user_id,
                'Pembayaran terverifikasi',
                'Pembayaran Rp'.number_format($t->total_price, 0, ',', '.')." untuk pesanan {$t->order_code} dinyatakan lunas.",
                $t->id
            );

            return null;
        });

        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        return response()->json(['message' => 'Pembayaran diverifikasi', 'data' => $transaction->fresh()]);
    }

    private function denyIfNotOwner(Request $request, Transaction $transaction): ?JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $transaction->user_id !== $user->id) {
            return response()->json(['message' => 'Pesanan tidak ditemukan'], 404);
        }

        return null;
    }

    private function statusMessage(Transaction $t, string $status): array
    {
        return match ($status) {
            'diterima' => ['Pesanan diterima', "Admin menerima pesanan {$t->order_code}."],
            'ditolak' => ['Pesanan ditolak', "Pesanan {$t->order_code} ditolak. Alasan: {$t->reject_reason}"],
            'diproses' => ['Pesanan diproses', "Pesanan {$t->order_code} sedang disiapkan oleh kantin."],
            'siap_diambil' => ['Pesanan siap diambil', "Pesanan {$t->order_code} sudah siap, silakan ambil di kantin."],
            'selesai' => ['Pesanan selesai', "Terima kasih! Pesanan {$t->order_code} selesai."],
        };
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Transaction $transaction)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Transaction $transaction)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Transaction $transaction)
    {
        //
    }
}
