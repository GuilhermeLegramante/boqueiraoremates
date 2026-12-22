<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('entry_first_parcel_business_id')
                ->nullable()
                ->after('entry_first_parcel_business')
                ->constrained('payment_methods')
                ->nullOnDelete();

            $table->foreignId('entry_first_parcel_comission_id')
                ->nullable()
                ->after('entry_first_parcel_comission')
                ->constrained('payment_methods')
                ->nullOnDelete();

            $table->foreignId('output_first_parcel_comission_id')
                ->nullable()
                ->after('output_first_parcel_comission')
                ->constrained('payment_methods')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entry_first_parcel_business_id');
            $table->dropConstrainedForeignId('entry_first_parcel_comission_id');
            $table->dropConstrainedForeignId('output_first_parcel_comission_id');
        });
    }
};
