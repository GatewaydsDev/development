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
                'title' => 'Product directory',
                'category' => 'Improvement',
                'released_on' => '2026-12-02',
                'summary' => 'The product list is easier to scan, and each product kind, rating, and thickness is chosen from one list.',
                'details' => [
                    'The list starts at five products per page, and that page size can be changed.',
                    'Product kind, STC rating, fire label, and thickness each come from one lookup.',
                    'A category, subcategory, and manufacturer can each keep one catalog photo.',
                    'The list thumbnail stays small. Opening it shows the sharp photo.',
                    'Search and add a product from the same field.',
                    'Specifications stay closed until they are opened.',
                ],
            ],
            [
                'title' => 'Windows and SCIF doors',
                'category' => 'Feature',
                'released_on' => '2026-12-02',
                'summary' => 'Windows have their own screen, and SCIF doors show the standard, the rating, and a catalog image.',
                'details' => [
                    'A window can store several STC ratings, thicknesses, weights, and class types.',
                    'Window finishes and glass are on that screen. Extra sections stay hidden when Parts is selected.',
                    'SCIF Standard and Ratings show on both SCIF door types, including wood veneer.',
                    'SCIF doors show cam lift hinges and a catalog image.',
                    'The STC field on SCIF hollow metal doors is labeled Ratings.',
                ],
            ],
            [
                'title' => 'Government opportunities',
                'category' => 'Feature',
                'released_on' => '2026-12-02',
                'summary' => 'SAM.gov contract opportunities are saved here and can be opened with their scope of work.',
                'details' => [
                    'The directory lists the saved opportunities. The title sits beside the solicitation number.',
                    'Each opportunity can show the scope of work from SAM.gov.',
                    'The selected week can be downloaded in one pass.',
                    'Recent notices refresh each morning. Requests pause after the daily quota is reached.',
                ],
            ],
            [
                'title' => 'Access and the sidebar',
                'category' => 'Improvement',
                'released_on' => '2026-12-03',
                'summary' => 'Super administrators manage levels by category, and client managers have their own menu.',
                'details' => [
                    'User administration is limited to super administrators.',
                    'Levels are grouped by category and subcategory, in the same order on the table and the permission list.',
                    'A category can gain a subcategory with the permissions selected for it.',
                    'Each role can hide company actions and project, bid, and takeoff sections.',
                    'Client managers use their own sidebar. Sidebar groups can be collapsed.',
                    'An employee account connects to one employee record. The timezone is saved with its country.',
                    'Activity done while impersonating someone is recorded on that session.',
                ],
            ],
            [
                'title' => 'Supplier quote requests',
                'category' => 'Feature',
                'released_on' => '2026-12-07',
                'summary' => 'A supplier request is sent from the sender’s own mailbox, and the letter can be saved and used again.',
                'details' => [
                    'The request goes out from that user’s Microsoft 365 mailbox.',
                    'The letter can be edited, then saved as a template with a category.',
                    'The signature uses the sender’s profile and the company.',
                    'Each opening’s product is listed in the request.',
                    'Saving the quotation asks whether to send. Products added to an opening stay on it.',
                    'Emails already sent are listed. The mailbox can be searched.',
                    'Every phone and email on a contact stays on that contact.',
                ],
            ],
            [
                'title' => 'Sales team pricing letter',
                'category' => 'Feature',
                'released_on' => '2026-12-07',
                'summary' => 'The sales team pricing letter is filled from the sender and the project.',
                'details' => [
                    'The letter picks up the sender and the project.',
                    'Sender details stay grouped when a line is empty.',
                ],
            ],
            [
                'title' => 'Document scanner',
                'category' => 'Feature',
                'released_on' => '2026-12-08',
                'summary' => 'An addendum or a drawing can be scanned for doors, door parts, windows, and window parts.',
                'details' => [
                    'Work holds an Addendum Scanner and a Drawing Scanner.',
                    'Keywords are grouped as normal doors, special doors, door parts, windows, and window parts.',
                    'Special doors include the lines Krieger sells: bullet resistant, blast, acoustic, radio frequency, forced entry, and SCIF.',
                    'Bullet resistant also matches bulletproof and ballistic. Blast also matches a pressure door.',
                    'A word can be saved for the next scan. Clear all removes the selected keywords.',
                    'A drawing scan crops a picture of each match.',
                ],
            ],
            [
                'title' => 'Contracts to sign',
                'category' => 'Feature',
                'released_on' => '2026-12-08',
                'summary' => 'An awarded job can be emailed for signature, and the letter is chosen from the shared email templates.',
                'details' => [
                    'Contract signing is under Work and lists awarded jobs.',
                    'The email is picked the same way as a supplier request: category, template, preview, and save.',
                    'A saved letter stays in Email templates and can be used on the next contract.',
                    'The message can include the recipient, the contract title, the job, the company, and the sign link.',
                    'The customer opens the link, signs, and the signed terms become the project contract.',
                ],
            ],
            [
                'title' => 'Client payments',
                'category' => 'Feature',
                'released_on' => '2026-12-08',
                'summary' => 'Signed contract terms show on Payments, and a due term can be charged by hand or each morning.',
                'details' => [
                    'A project contract holds the payment terms. Only a signed contract appears for the client.',
                    'Client managers open Payments from Account. The card number shows the card brand.',
                    'A term can be paid now, or set to charge automatically when it is due.',
                    'Automatic terms that are due are charged each morning when a card is on file.',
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
