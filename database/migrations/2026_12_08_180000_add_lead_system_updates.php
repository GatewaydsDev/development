<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * @return list<array{title: string, category: string, summary: string, released_on: string, details: list<string>}>
     */
    private function entries(): array
    {
        return [
            [
                'title' => 'Leads',
                'category' => 'Feature',
                'released_on' => '2026-12-08',
                'summary' => 'A lead is recorded when it arrives, with the sender, the job, and the contractor that can be used again.',
                'details' => [
                    'Work starts with Leads.',
                    'Record who sent the lead, the job, the city, and the day it arrived.',
                    'How it arrived shows only the matching fields: a phone, the email, a website, who referred it, or a short note.',
                    'An email keeps From, Received, To, Cc, and Subject.',
                    'The contractor or subcontractor is chosen from the saved companies. A new company is added in a popup and can be used again.',
                    'Each lead can keep several facts, including the email that should receive the final bid.',
                    'Edit, Remove, and Return stay at the top while the page scrolls. Return goes back to the last page.',
                    'Dropdowns open on the page and close when you click outside.',
                ],
            ],
            [
                'title' => 'Lead emails and follow-ups',
                'category' => 'Feature',
                'released_on' => '2026-12-08',
                'summary' => 'The introduction email and the follow-up email are chosen on the lead, and a follow-up can be saved for later.',
                'details' => [
                    'Introduction email and Follow up email each pick a shared email template by category.',
                    'Write this email opens the mailbox with that letter and the contractor.',
                    'A follow-up or a reminder can be saved with a date and a note.',
                    'Introduction email is no longer a separate item in the sidebar.',
                ],
            ],
            [
                'title' => 'Adding a project',
                'category' => 'Improvement',
                'released_on' => '2026-12-08',
                'summary' => 'Add project lists the steps, starting from the lead and the introduction email.',
                'details' => [
                    'The first step is the lead. The introduction email asks for the drawings and the addendums.',
                    'The Work menu follows that same order through the scanner, takeoff, quotations, bid, contract, and project control.',
                ],
            ],
            [
                'title' => 'Quotation delete and takeoff quotes',
                'category' => 'Fix',
                'released_on' => '2026-12-08',
                'summary' => 'A quotation can be deleted after a confirmation, and the quotes column on a takeoff opening opens again.',
                'details' => [
                    'Customer quotations and supplier quotations have a Delete button. A confirmation asks before the quotation is removed.',
                    'Opening the quotes column on a takeoff opening no longer fails.',
                ],
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->entries() as $entry) {
            if (DB::table('system_updates')->where('title', $entry['title'])->exists()) {
                continue;
            }

            DB::table('system_updates')->insert([
                'uuid' => (string) Str::uuid(),
                'title' => $entry['title'],
                'summary' => $entry['summary'],
                'category' => $entry['category'],
                'released_on' => $entry['released_on'],
                'details' => json_encode($entry['details']),
                'commits' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('system_updates')->whereIn('title', array_column($this->entries(), 'title'))->delete();
    }
};
