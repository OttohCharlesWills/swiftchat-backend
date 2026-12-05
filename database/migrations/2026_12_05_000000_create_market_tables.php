<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('market_stores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('market_brands', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('logo_path')->nullable();
            $t->timestamps();
        });

        Schema::create('market_wallets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('balance')->default(0);
            $t->timestamps();
        });

        Schema::create('market_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type'); // deposit | ad_spend
            $t->unsignedBigInteger('amount');
            $t->string('status')->default('pending'); // pending | success | failed
            $t->string('reference')->nullable()->unique();
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        Schema::create('market_ads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('image_path')->nullable();
            $t->string('shop_address');
            $t->json('states');
            $t->json('lgas')->nullable();
            $t->unsignedSmallInteger('hours');
            $t->unsignedBigInteger('cost');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->index();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('market_viewer_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('state');
            $t->string('lga')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['market_viewer_locations', 'market_ads', 'market_transactions', 'market_wallets', 'market_brands', 'market_stores'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};