<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zamanlanmış yayın birleştirilmiş yazıları geri yayınlıyordu (Blog::scopeDue düzeltildi).
 * Yeniden yayına çıkmış olanlar tekrar taslağa alınır; 301 yönlendirmeleri zaten kayıtlı.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('blogs')->whereNotNull('merged_into_id')->where('status', 1)->update(['status' => 0]);
    }

    public function down(): void {}
};
