<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('contact_directory_email_templates')
            ->select(['id', 'subject', 'body'])
            ->orderBy('id')
            ->each(function (object $template): void {
                $subject = $this->swap((string) $template->subject);
                $body = $this->swap((string) $template->body);

                if ($subject === (string) $template->subject && $body === (string) $template->body) {
                    return;
                }

                DB::table('contact_directory_email_templates')
                    ->where('id', $template->id)
                    ->update([
                        'subject' => $subject,
                        'body' => $body,
                    ]);
            });
    }

    public function down(): void
    {
    }

    private function swap(string $text): string
    {
        $marker = "\x1Ecompany\x1E";
        $text = str_ireplace('Gateway Door Systems LLC', $marker, $text);
        $text = str_ireplace('Gateway Door Systems', $marker, $text);

        return str_replace($marker, '{{company_name}}', $text);
    }
};
