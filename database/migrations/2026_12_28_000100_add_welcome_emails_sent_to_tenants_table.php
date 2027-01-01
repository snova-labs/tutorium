<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            // A log of what has gone out, not a record of where the academy has got to: progress
            // is derived from their data every time, so this column can only ever stop a message
            // being sent twice (SL-405).
            $table->json('welcome_emails_sent')->nullable()->after('trial_reminders_sent');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('welcome_emails_sent');
        });
    }
};
