<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_pro_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 64);
            $table->string('provider', 32);
            $table->text('secret');
            $table->timestamps();
            $table->unique(['channel_code', 'provider']);
        });
        Schema::create('analytics_pro_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->char('deduplication_key', 64)->unique();
            $table->string('channel_code', 64);
            $table->string('event_name', 40);
            $table->string('source', 24);
            $table->char('currency', 3)->nullable();
            $table->decimal('value', 18, 4)->nullable();
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->index(['channel_code', 'event_name', 'occurred_at'], 'ap_channel_event_date');
            $table->index('occurred_at');
        });
        Schema::create('analytics_pro_transaction_keys', function (Blueprint $table) {
            $table->char('deduplication_key', 64)->primary();
        });
        Schema::create('analytics_pro_event_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_row_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->decimal('price', 18, 4)->nullable();
            $table->foreign('event_row_id', 'ap_item_event_fk')->references('id')->on('analytics_pro_events')->cascadeOnDelete();
            $table->index(['product_id', 'event_row_id'], 'ap_product_event');
        });
        Schema::create('analytics_pro_consent', function (Blueprint $table) {
            $table->uuid('receipt')->primary();
            $table->string('channel_code', 64);
            $table->boolean('analytics');
            $table->timestamp('decided_at');
            $table->timestamp('expires_at')->index();
        });
        Schema::create('analytics_pro_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id');
            $table->string('provider', 32);
            $table->string('status', 32);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'provider']);
            $table->index(['status', 'updated_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('analytics_pro_deliveries');
        Schema::dropIfExists('analytics_pro_consent');
        Schema::dropIfExists('analytics_pro_event_items');
        Schema::dropIfExists('analytics_pro_transaction_keys');
        Schema::dropIfExists('analytics_pro_events');
        Schema::dropIfExists('analytics_pro_credentials');
    }
};
