<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C4 — invoices + invoice line items.
 *
 * One invoice per shipment (unique shipment_id; nullable for ad-hoc invoices).
 * Totals are stored in decimal dollars so statements and the admin editor can
 * recompute without re-deriving the shipment rate. `payment_capture_id` links
 * the invoice to the capture that settled it (null when marked paid manually).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shipment_id')->nullable()->unique()->constrained('shipments')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('guest_email')->nullable();
                $table->string('number')->unique();
                $table->string('status', 20)->default('unpaid'); // unpaid, paid, void
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->decimal('fees', 12, 2)->default(0);
                $table->decimal('total', 12, 2)->default(0);
                $table->string('currency', 3)->default('USD');
                $table->date('due_date')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->foreignId('payment_capture_id')->nullable()->constrained('payment_captures')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at']);
                $table->index(['user_id', 'status']);
                $table->index('guest_email');
                $table->index('created_at');
            });
        }

        if (! Schema::hasTable('invoice_items')) {
            Schema::create('invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->string('description');
                $table->decimal('qty', 10, 2)->default(1);
                $table->decimal('unit_amount', 12, 2)->default(0);
                $table->decimal('amount', 12, 2)->default(0);
                $table->timestamps();

                $table->index('invoice_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
