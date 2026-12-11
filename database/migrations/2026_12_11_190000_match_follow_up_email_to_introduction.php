<?php

use App\Support\IntroductionEmailLayout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('contact_directory_email_templates')
            ->where(function ($query): void {
                $query->where('name', 'like', '%Follow%')
                    ->orWhere('category', 'like', '%Follow%');
            })
            ->update([
                'subject' => IntroductionEmailLayout::followUpSubject(),
                'body' => IntroductionEmailLayout::followUpHtml(),
            ]);
    }

    public function down(): void
    {
    }
};
