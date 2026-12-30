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
                'title' => 'Email templates and compose drafts',
                'category' => 'Improvement',
                'released_on' => '2026-12-29',
                'summary' => 'Saved email templates keep their layout when AI loads them, and compose can draft a new letter without sending it.',
                'details' => [
                    'Loading a saved template keeps the background color, images, colors, and sections from that template.',
                    'Compose AI can fill a new email from a saved template. Nothing is sent until Send is clicked.',
                    'The template builder keeps header, logo, colors, and footer sections on a generated layout.',
                    'Failed fields are highlighted and the page scrolls to the first one.',
                ],
            ],
            [
                'title' => 'System update notice',
                'category' => 'Improvement',
                'released_on' => '2026-12-29',
                'summary' => 'After an automatic update, Super Administrators see a short summary and a More info button.',
                'details' => [
                    'The updated notice still tells everyone that the system updated automatically.',
                    'Super Administrators also see a short list of recent changes.',
                    'More info opens the System updates page.',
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
