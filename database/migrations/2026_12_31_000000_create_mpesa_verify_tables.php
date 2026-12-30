<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mpesa_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('idempotency_key')->nullable()->unique();
            $table->string('status', 20)->index();
            $table->string('phone', 12);
            $table->unsignedInteger('amount');
            $table->string('reference', 12)->index();
            $table->string('description', 13);
            $table->string('checkout_request_id')->nullable()->unique();
            // Values reported by the callback. Daraja's status query does not return them.
            $table->string('receipt')->nullable()->index();
            $table->decimal('callback_amount', 12, 2)->nullable();
            $table->string('result_code', 20)->nullable();
            $table->string('result_description')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mpesa_c2b_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->string('shortcode', 20);
            $table->decimal('amount', 12, 2);
            $table->string('reference')->nullable()->index();
            $table->string('transaction_time', 14)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_c2b_receipts');
        Schema::dropIfExists('mpesa_payments');
    }
};
