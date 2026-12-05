<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('avatar_preset', 'android')->update(['avatar_preset' => 'leao']);
    }

    public function down(): void {}
};
