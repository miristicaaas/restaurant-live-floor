<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('area', 40);
            $table->unsignedSmallInteger('seats');
            $table->string('shape', 10);
            // Titik tengah dan ukuran dalam satuan denah (lebar denah 1000).
            $table->unsignedSmallInteger('x');
            $table->unsignedSmallInteger('y');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('token', 40)->unique(); // Isi kode QR.
            $table->timestamp('dirty_since')->nullable();
        });

        Schema::create('visits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('party_size');
            $table->timestamp('seated_at');
            $table->timestamp('waiter_called_at')->nullable();
            $table->timestamp('bill_requested_at')->nullable();
            $table->timestamp('closed_at')->nullable()->index();
            $table->unsignedInteger('subtotal')->nullable();
            $table->unsignedInteger('service')->nullable();
            $table->unsignedInteger('tax')->nullable();
            $table->unsignedInteger('total')->nullable();
            $table->string('payment_method', 10)->nullable();
            $table->boolean('is_simulated')->default(false);
        });

        // Satu kunjungan bisa memakai beberapa meja yang digabung.
        Schema::create('visit_tables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dining_table_id')->constrained()->restrictOnDelete();
            $table->timestamp('released_at')->nullable();
        });

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('name', 100);
            $table->string('phone', 20);
            $table->unsignedSmallInteger('party_size');
            $table->foreignId('dining_table_id')->constrained()->restrictOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at');
            $table->string('status', 12);
        });

        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('category', 20);
            $table->string('description', 200);
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('prep_minutes');
            $table->string('photo', 60);
            $table->unsignedSmallInteger('position');
            $table->boolean('is_available')->default(true);
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_key')->unique(); // Ketukan ganda di HP tidak menjadi dua pesanan.
            $table->string('source', 10);
            $table->timestamp('placed_at')->index();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);       // Nama dan harga disalin, jadi bon lama
            $table->unsignedInteger('price'); // tidak berubah saat menu diubah.
            $table->unsignedSmallInteger('quantity');
            $table->string('note', 120)->nullable();
            $table->string('status', 12)->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
        });

        // Jam restoran: sama dengan jam asli, kecuali saat simulasi mempercepatnya.
        Schema::create('restaurant_clock', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->timestamp('real_base', 3);
            $table->timestamp('restaurant_base', 3);
            $table->unsignedSmallInteger('speed');
            $table->boolean('is_running')->default(false);
            $table->timestamp('ticked_at', 3)->nullable();
        });

        foreach ([
            // Satu meja hanya bisa dipakai satu kunjungan yang masih berjalan.
            'CREATE UNIQUE INDEX visit_tables_one_open_visit ON visit_tables (dining_table_id) WHERE released_at IS NULL',
            // Dua reservasi untuk meja yang sama tidak boleh beririsan waktunya.
            'CREATE EXTENSION IF NOT EXISTS btree_gist',
            "ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap EXCLUDE USING gist (
                dining_table_id WITH =, tsrange(starts_at, ends_at) WITH &&
            ) WHERE (status IN ('booked', 'seated'))",
            'ALTER TABLE reservations ADD CONSTRAINT reservations_time_check CHECK (ends_at > starts_at AND party_size > 0)',
            "ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('booked', 'seated', 'completed', 'cancelled', 'no_show'))",
            'ALTER TABLE visits ADD CONSTRAINT visits_party_check CHECK (party_size > 0)',
            'ALTER TABLE visits ADD CONSTRAINT visits_total_check CHECK (closed_at IS NULL OR (closed_at >= seated_at AND total = subtotal + service + tax))',
            "ALTER TABLE visits ADD CONSTRAINT visits_payment_check CHECK (payment_method IN ('cash', 'card', 'qris'))",
            'ALTER TABLE dining_tables ADD CONSTRAINT dining_tables_seats_check CHECK (seats > 0)',
            'ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_check CHECK (quantity BETWEEN 1 AND 20)',
            "ALTER TABLE order_items ADD CONSTRAINT order_items_status_check CHECK (status IN ('queued', 'cooking', 'ready', 'served', 'cancelled'))",
            "ALTER TABLE orders ADD CONSTRAINT orders_source_check CHECK (source IN ('guest', 'staff'))",
        ] as $sql) {
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        foreach (['restaurant_clock', 'order_items', 'orders', 'menu_items', 'reservations', 'visit_tables', 'visits', 'dining_tables'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
