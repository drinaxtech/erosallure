<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_pro_daily_counts', function (Blueprint $table) {
            $table->string('channel_code', 64);
            $table->date('day');
            $table->string('event_name', 40);
            $table->unsignedBigInteger('total')->default(0);
            $table->primary(['channel_code', 'day', 'event_name'], 'ap_daily_counts_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_pro_daily_counts');
    }
};
