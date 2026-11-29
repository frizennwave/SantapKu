<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('order_code', 20)->unique();
            $table->decimal('total_price', 12, 2);
            $table->enum('order_status', ['pending', 'diterima', 'diproses', 'siap_diambil', 'selesai', 'ditolak', 'dibatalkan'])->default('pending');
            $table->enum('payment_method', ['tunai', 'transfer', 'qris']);
            $table->enum('payment_status', ['belum_bayar', 'menunggu_verifikasi', 'lunas'])->default('belum_bayar');
            $table->string('payment_proof')->nullable();
            $table->text('notes')->nullable();
            $table->string('reject_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'order_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
