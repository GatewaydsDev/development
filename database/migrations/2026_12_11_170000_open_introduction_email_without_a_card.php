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
                $query->where('name', 'Email Introduction')
                    ->orWhere(function ($inner): void {
                        $inner->where('name', 'like', '%Introduction%')
                            ->where('category', 'like', '%Introduction%');
                    });
            })
            ->update([
                'subject' => IntroductionEmailLayout::subject(),
                'body' => IntroductionEmailLayout::html(),
            ]);
    }

    public function down(): void
    {
    }
};
