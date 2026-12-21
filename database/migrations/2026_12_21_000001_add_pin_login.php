<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // A 6-digit PIN for logging in on the app, hashed like the password.
            $table->string('pin')->nullable()->after('password');
            $table->timestamp('pin_set_at')->nullable()->after('pin');
            // Wrong PINs in a row: at 5 the PIN stops working until the password sets a new one.
            $table->unsignedTinyInteger('pin_failures')->default(0)->after('pin_set_at');
        });

        // Phones that log in with the PIN alone; any other phone gets a code first.
        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('name', 120)->nullable();
            // The app sign-in this phone made last, so signing it out forgets the phone too.
            $table->uuid('family_id')->nullable()->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pin', 'pin_set_at', 'pin_failures']);
        });
    }
};
