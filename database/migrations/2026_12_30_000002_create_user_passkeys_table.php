<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Provision the normalised `user_passkeys` table for pure-PHP WebAuthn passkeys.
     */
    public function up(): void
    {
        if (Schema::hasTable('user_passkeys')) {
            return;
        }

        Schema::create('user_passkeys', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('passkey_label', 100);
            $table->text('credential_id');
            $table->char('credential_id_hash', 64)->unique();
            $table->text('public_key_pem');
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->json('transports_json')->nullable();
            $table->string('aaguid', 64)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    /**
     * Drop the `user_passkeys` table cleanly on rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_passkeys');
    }
};
