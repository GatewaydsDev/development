<?php

namespace Database\Seeders;

use App\Models\SecurityManual;
use Illuminate\Database\Seeder;

class SecurityManualSeeder extends Seeder
{
    public function run(): void
    {
        $manuals = [
            [
                'title' => 'All-employee security manual',
                'version' => '1.0',
                'role_scope' => 'all',
                'summary' => 'Office, estimating, shop, and field rules for spotting scams, protecting devices, and improving the way we work.',
                'content' => <<<'MD'
## How we work
Security is part of the job for every person at Gateway. When something looks wrong, stop and report it. A near miss is useful. We update this manual when a report shows a better way to work.

## Office and estimating
- Use your own login. Do not share passwords or one-time codes.
- Check the sender address before opening a link or an attachment.
- A rush request to change where money is sent is a stop-work moment.

## Shop, warehouse, and field
- Keep phones, tablets, and laptops with you. Lock the screen when you step away.
- Do not join an unknown wireless network to open drawings.
- Report a lost or stolen device the same day.

## First 15 minutes
1. **Suspicious link or login.** Stop. Do not enter a password. Tell a manager and file a phishing report.
2. **Payment change request.** Do not update banking from the email. Call a phone number already on file.
3. **Lost phone, tablet, or laptop.** Report it as a lost device so access can be cut off.
4. **Ransomware or a pop-up that locks the screen.** Disconnect from the network if you can do that safely, then call a manager. Do not pay from the pop-up.
MD,
            ],
            [
                'title' => 'Estimating payment-change rule',
                'version' => '1.0',
                'role_scope' => 'estimating',
                'summary' => 'Estimators confirm payment instructions by phone before a quote or vendor record changes.',
                'content' => <<<'MD'
## Estimating
- A new routing number, wire instruction, or "updated remittance" email is not enough.
- Call a known number already stored on the vendor. Do not use a number from the same email.
- Write the report under **Payment change request** if the message was unexpected.
- Quote files and prices stay inside the workspace. Do not forward a full proposal to a new address you were given only by email.
MD,
            ],
            [
                'title' => 'Field and shop device rule',
                'version' => '1.0',
                'role_scope' => 'field_crew',
                'summary' => 'Crews protect phones, tablets, and drawings on the job and in the shop.',
                'content' => <<<'MD'
## Field and shop
- Lock the device when you set it down, including in the truck and on the shop bench.
- Do not photograph a full drawing set into a personal camera roll to "send it quickly."
- If a device is missing, file **Lost device** before the end of the shift.
- A pop-up that demands payment is a **phishing** report, not something the crew pays.
MD,
            ],
            [
                'title' => 'Physical access checklist',
                'version' => '1.0',
                'role_scope' => 'all',
                'summary' => 'Office, laptop, and server controls that sit outside the application.',
                'content' => <<<'MD'
## Server
- Forge access is limited to named people, with its own two-factor sign-in.
- Use SSH keys. Do not share a server password.
- Leave automatic operating-system security updates enabled.

## Workstations
- Encrypt the disk and lock the screen when you step away.
- Do not share a Windows or Mac login for anyone who opens quotes, bids, or drawings.

## Office
- Sign visitors in and stay with them.
- Put printed bids and drawings away when the room is empty.

## Backups and disposal
- Database and file backups stay encrypted, with access limited to the same people who can open Forge.
- Wipe a laptop before it leaves, and shred printed federal contract information.
MD,
            ],
            [
                'title' => 'Shop and warehouse handoff',
                'version' => '1.0',
                'role_scope' => 'shop_warehouse',
                'summary' => 'Receiving and shipping staff confirm delivery changes with a known contact.',
                'content' => <<<'MD'
## Shop and warehouse
- A last-minute change to a delivery address or a freight account needs a callback to a number already on file.
- Do not release material because a text says a new driver is authorized.
- File **Workflow friction** when the receiving steps themselves are getting in the way of a safe handoff.
MD,
            ],
        ];

        foreach ($manuals as $manual) {
            SecurityManual::query()->updateOrCreate(
                ['title' => $manual['title'], 'version' => $manual['version']],
                [
                    'summary' => $manual['summary'],
                    'content' => $manual['content'],
                    'role_scope' => $manual['role_scope'],
                    'is_published' => true,
                    'published_at' => now(),
                ],
            );
        }
    }
}
