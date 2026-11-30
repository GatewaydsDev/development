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
                'title' => 'Supplier quotations',
                'category' => 'Feature',
                'released_on' => '2026-11-30',
                'summary' => 'A takeoff can hold several supplier quotations, and each quotation can be filled from its PDF.',
                'details' => [
                    'Supplier quotations are their own list, separate from the takeoff.',
                    'One takeoff can have quotes from different suppliers. The same supplier is not added twice.',
                    'The quote number is filled in and can be changed. Each quote is its own tab.',
                    'Uploading the quote PDF fills in as much of the form as it can read.',
                    'The list shows the supplier, quote number, openings, products, item count, and total. Dates use month, day, and year.',
                ],
            ],
            [
                'title' => 'Approve one quote on an opening',
                'category' => 'Feature',
                'released_on' => '2026-11-30',
                'summary' => 'The quotes for an opening show on the takeoff, and one quote is approved before its products are used.',
                'details' => [
                    'Each opening shows the quotes linked to it.',
                    'Approving a quote makes it the quote for that opening. Approving it again clears the choice.',
                    'The products and prices from the approved quote show on the opening.',
                    'The opening estimate uses that approved product total.',
                ],
            ],
            [
                'title' => 'Opening price, tax, profit, and margin',
                'category' => 'Improvement',
                'released_on' => '2026-11-30',
                'summary' => 'Sales tax is on the product row, and the profit percent keeps the selling price in step when the cost changes.',
                'details' => [
                    'Choosing a sales tax adds that rate to the product price. The state name and rate stay readable.',
                    'Profit and margin are percents. Setting either one updates the selling price.',
                    'Changing the sales tax keeps that profit percent and rebuilds the selling price from the new cost.',
                    'Supply markup prices the products. Install markup prices the labor. Fees stay in the cost.',
                ],
            ],
            [
                'title' => 'Takeoff revisions',
                'category' => 'Feature',
                'released_on' => '2026-11-30',
                'summary' => 'A takeoff keeps each revision, and the latest one sets the status.',
                'details' => [
                    'Revisions sit at the bottom of the takeoff, on every tab.',
                    'Each revision has a number, status, date, the person who revised it, and notes.',
                    'The person and today\'s date are filled in on a new revision.',
                    'The latest revision sets the takeoff number and status. Dates use month, day, and year.',
                ],
            ],
            [
                'title' => 'Supplier contacts',
                'category' => 'Feature',
                'released_on' => '2026-11-30',
                'summary' => 'A supplier contact stores the company, website, and the products or services that supplier sells.',
                'details' => [
                    'Choosing Supplier shows the supplier name, website, and contact info.',
                    'The products or services that supplier sells can be added on the contact.',
                    'The contact list shows the supplier first, then the person.',
                    'Saving a contact returns to the contact list.',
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
