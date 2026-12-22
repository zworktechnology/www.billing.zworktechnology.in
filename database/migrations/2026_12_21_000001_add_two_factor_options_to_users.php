<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Choice of sign-in code: WhatsApp, email or an authenticator app, plus recovery codes. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('authenticator_secret')->nullable();               // encrypted by the model
            $table->timestamp('authenticator_enabled_at')->nullable();
            $table->unsignedBigInteger('authenticator_last_step')->nullable(); // last 30-second step used: stops code reuse
            $table->string('two_factor_main', 16)->nullable();              // null = app if set up, else WhatsApp
            $table->json('two_factor_off')->nullable();                     // methods the user turned off
            $table->text('recovery_codes')->nullable();                     // encrypted by the model
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['authenticator_secret', 'authenticator_enabled_at', 'authenticator_last_step', 'two_factor_main', 'two_factor_off', 'recovery_codes']);
        });
    }
};
