<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_events', function (Blueprint $table): void {
            $table->id();

            // One row per distinct fault, not per occurrence. A broken endpoint hit a thousand
            // times is one thing to fix, and a thousand rows would bury the one new fault that
            // appeared beside it.
            $table->string('fingerprint', 64)->unique();

            $table->string('kind', 16);
            $table->string('exception');
            $table->text('message');
            $table->string('file', 1024)->nullable();
            $table->unsignedInteger('line')->nullable();

            // Where it happened, as far as we can say without storing anybody's data: the route
            // or the job's class name, and which academy, by id alone.
            $table->string('origin', 512)->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();

            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');

            // When somebody was last told. Null means nobody has been.
            $table->timestamp('alerted_at')->nullable();
            $table->unsignedInteger('alerts_sent')->default(0);

            // Set when a person says this one is dealt with. A later occurrence clears it: the
            // fault came back, so it is not dealt with after all.
            $table->timestamp('resolved_at')->nullable();

            $table->timestamps();

            $table->index(['resolved_at', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_events');
    }
};
