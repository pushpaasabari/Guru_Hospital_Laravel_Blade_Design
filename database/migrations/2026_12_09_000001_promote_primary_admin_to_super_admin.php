<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        // Promote the primary owner/administrator account to Super Admin
        $preferredEmails = ['pushpaasabari@gmail.com', 'admin@guruhospital.local'];
        $promoted = false;

        foreach ($preferredEmails as $email) {
            $match = DB::table('users')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($match) {
                DB::table('users')
                    ->where('id', $match->id)
                    ->update([
                        'role' => 'super_admin',
                        'password_change_enabled' => true,
                    ]);
                $promoted = true;
                break;
            }
        }

        if (!$promoted && !DB::table('users')->where('role', 'super_admin')->exists()) {
            $firstAdmin = DB::table('users')
                ->where('role', 'administrator')
                ->orderBy('id')
                ->first();

            if ($firstAdmin) {
                DB::table('users')
                    ->where('id', $firstAdmin->id)
                    ->update([
                        'role' => 'super_admin',
                        'password_change_enabled' => true,
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        DB::table('users')
            ->where('role', 'super_admin')
            ->update(['role' => 'administrator']);
    }
};
