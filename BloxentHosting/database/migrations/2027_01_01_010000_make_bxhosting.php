<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bxhosting_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('service_id')->index();
            $table->unsignedBigInteger('server_id')->nullable()->index();
            $table->string('kind', 20);
            $table->string('state', 12)->index();
            $table->boolean('held')->default(false);
            $table->string('login', 60)->default('');
            $table->string('domain', 253)->nullable()->index();
            $table->string('there', 120)->nullable();
            $table->text('word')->nullable();
            $table->text('what')->nullable();
            $table->text('memo')->nullable();
            $table->text('seen')->nullable();
            $table->string('said', 500)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('next_at')->nullable()->index();
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('made_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_bxhosting_accounts');
    }
};
