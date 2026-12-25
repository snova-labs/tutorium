<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every licence we have ever issued (SL-503).
 *
 * Control-plane, not tenant data: a self-hosted customer may have no tenant in this database at
 * all, which is rather the point of them running their own copy.
 *
 * The signed envelope is stored verbatim beside the claims. The claims are there so the console
 * can list and search what we sold; the envelope is there because it is the artefact itself, and
 * re-signing the same claims would produce a different file. A customer who loses their licence
 * should be sent the same bytes back, not a second licence that happens to say the same thing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_licences', function (Blueprint $table): void {
            $table->id();
            // The human-facing identifier that appears inside the file: LIC-2026-0001.
            $table->string('licence_id', 32)->unique();
            $table->string('licensee', 160);
            // Set when the customer also exists here as a tenant; null for a pure self-hosted
            // customer, which is the common case.
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issued_on');
            $table->date('expires_on');
            // Null is unlimited, which is a different thing from a cap of zero.
            $table->unsignedInteger('max_learners')->nullable();
            $table->json('features');
            $table->text('notes')->nullable();
            $table->longText('envelope');
            // The public half this was signed against, so a licence issued under a rotated key can
            // still be told apart from one issued under the current one.
            $table->string('public_key', 64);
            $table->foreignId('issued_by_operator_id')->constrained('operators')->restrictOnDelete();
            $table->timestamps();

            $table->index(['licensee', 'expires_on']);
            $table->index('expires_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_licences');
    }
};
