<?php

namespace Database\Seeders;

use App\Models\SecurityQuizQuestion;
use Illuminate\Database\Seeder;

class SecurityQuizSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->questions() as $question) {
            $record = SecurityQuizQuestion::query()->updateOrCreate(
                ['code' => $question['code']],
                [
                    'topic' => $question['topic'],
                    'prompt' => $question['prompt'],
                    'explanation' => $question['explanation'],
                    'is_active' => true,
                ],
            );

            foreach ($question['choices'] as $position => $choice) {
                $record->choices()->updateOrCreate(
                    ['code' => $choice['code']],
                    [
                        'label' => $choice['label'],
                        'is_correct' => $choice['correct'],
                        'position' => $position + 1,
                    ],
                );
            }
        }
    }

    /**
     * @return list<array{code: string, topic: string, prompt: string, explanation: string, choices: list<array{code: string, label: string, correct: bool}>}>
     */
    private function questions(): array
    {
        return [
            [
                'code' => 'email-lookalike',
                'topic' => 'email',
                'prompt' => 'A message about a revised invoice arrives from billing@gateway-ds.co. The company domain is gateway-ds.com. What should you do?',
                'explanation' => 'A one-letter domain change is a common trick. Do not reply or open the link. Report the message, and confirm any payment change with a person you already know.',
                'choices' => [
                    ['code' => 'reply', 'label' => 'Reply with the last invoice so they can match it.', 'correct' => false],
                    ['code' => 'link', 'label' => 'Open the link, then forward the thread to accounting.', 'correct' => false],
                    ['code' => 'report', 'label' => 'Do not reply or open the link. Report the message and confirm any payment change through a known contact.', 'correct' => true],
                    ['code' => 'personal', 'label' => 'Forward it to your personal email so you can inspect it later.', 'correct' => false],
                ],
            ],
            [
                'code' => 'email-wire',
                'topic' => 'email',
                'prompt' => 'A supplier you know emails from their usual address and says their bank account changed today. They ask you to send the deposit to the new account before noon.',
                'explanation' => 'A real mailbox can be taken over. Bank changes are confirmed by calling the number already on file. Do not change payment details from the email, and do not paste the thread into an unapproved tool.',
                'choices' => [
                    ['code' => 'pay', 'label' => 'Update the account and send the deposit so the order is not delayed.', 'correct' => false],
                    ['code' => 'reply', 'label' => 'Reply in the same thread and ask them to confirm the new account there.', 'correct' => false],
                    ['code' => 'call', 'label' => 'Stop. Call the supplier on the phone number already on file, and do not change payment details from the email.', 'correct' => true],
                    ['code' => 'ai', 'label' => 'Paste the email into a public AI chat and ask whether it looks real.', 'correct' => false],
                ],
            ],
            [
                'code' => 'email-attachment',
                'topic' => 'email',
                'prompt' => 'You receive an unexpected zip file named "Updated quote — open immediately" from an address you do not recognize.',
                'explanation' => 'Unexpected archives are a common way to deliver malware. Leave the file unopened, report it, and ask a known contact whether they actually sent something.',
                'choices' => [
                    ['code' => 'open', 'label' => 'Open it, because the computer has antivirus.', 'correct' => false],
                    ['code' => 'report', 'label' => 'Leave it unopened and report it. Ask through a known contact whether a file was really sent.', 'correct' => true],
                    ['code' => 'coworker', 'label' => 'Forward it to a coworker so they can open it first.', 'correct' => false],
                    ['code' => 'website', 'label' => 'Upload it to a free scanning website.', 'correct' => false],
                ],
            ],
            [
                'code' => 'email-ai',
                'topic' => 'email',
                'prompt' => 'You want help wording a reply. The thread includes a customer facility address, a drawing name, and the price you offered.',
                'explanation' => 'Prices, facility details, and drawing names are work information. Draft the reply yourself, or use an approved company tool, and leave those details out of unapproved AI tools.',
                'choices' => [
                    ['code' => 'paste', 'label' => 'Paste the whole thread into a personal AI account so the reply sounds polished.', 'correct' => false],
                    ['code' => 'partial', 'label' => 'Copy only the price and the facility address into the AI tool.', 'correct' => false],
                    ['code' => 'approved', 'label' => 'Draft it yourself, or use an approved company tool, and leave customer details, prices, and drawing names out of unapproved AI tools.', 'correct' => true],
                    ['code' => 'personal', 'label' => 'Send the thread to your personal mailbox and use the AI tool there.', 'correct' => false],
                ],
            ],
            [
                'code' => 'quote-forward',
                'topic' => 'quote',
                'prompt' => 'A coworker asks you to forward yesterday’s quote, including the margin and the customer contact list, to their personal email so they can review it at home.',
                'explanation' => 'Pricing, margins, and contact lists stay in the company system. Review the quote together on a company account instead of sending it to a personal mailbox or a public link.',
                'choices' => [
                    ['code' => 'send', 'label' => 'Send it. They already work here.', 'correct' => false],
                    ['code' => 'margin', 'label' => 'Send only the margin and keep the contact list.', 'correct' => false],
                    ['code' => 'company', 'label' => 'Keep the quote in the company system and review it together on a company account.', 'correct' => true],
                    ['code' => 'link', 'label' => 'Put the quote on a public link and text them the link.', 'correct' => false],
                ],
            ],
            [
                'code' => 'quote-public-link',
                'topic' => 'quote',
                'prompt' => 'An outside estimator asks for a quick look at a bid and suggests a public share link that anyone with the link can open.',
                'explanation' => 'A link that opens for anyone can leak a bid. Share it only with the named recipient through the company system, after you confirm who they are.',
                'choices' => [
                    ['code' => 'send', 'label' => 'Create the public link and send it so the bid stays on schedule.', 'correct' => false],
                    ['code' => 'expire', 'label' => 'Create the public link, but set it to expire tomorrow.', 'correct' => false],
                    ['code' => 'named', 'label' => 'Decline the public link. Share the bid only with the approved recipient through the company system.', 'correct' => true],
                    ['code' => 'chat', 'label' => 'Post the PDF in a project chat that includes the whole company and the customer.', 'correct' => false],
                ],
            ],
            [
                'code' => 'quote-urgent-revision',
                'topic' => 'quote',
                'prompt' => 'Someone you have not worked with emails, "Please send the revised quote today," and asks you to lower the price in the reply. The address is close to a real customer’s address, but it is not the same.',
                'explanation' => 'Urgent revised-quote requests are a common lure. Do not send pricing until you verify the request with the customer contact already saved on the job.',
                'choices' => [
                    ['code' => 'send', 'label' => 'Send the revised price so the job is not lost.', 'correct' => false],
                    ['code' => 'history', 'label' => 'Reply with the full quote history so they can see the last number.', 'correct' => false],
                    ['code' => 'verify', 'label' => 'Do not send pricing. Verify the request with the customer contact already saved on the job.', 'correct' => true],
                    ['code' => 'everyone', 'label' => 'Forward the request to every estimator so someone answers quickly.', 'correct' => false],
                ],
            ],
            [
                'code' => 'quote-contacts',
                'topic' => 'quote',
                'prompt' => 'A vendor asks you to email your customer and supplier contact list so they can "make sure the quote goes to the right people."',
                'explanation' => 'A contact list is valuable to an attacker. Share a contact only when that person is supposed to receive that specific quote.',
                'choices' => [
                    ['code' => 'sheet', 'label' => 'Send the list as a spreadsheet.', 'correct' => false],
                    ['code' => 'names', 'label' => 'Send the names only, without email addresses.', 'correct' => false],
                    ['code' => 'refuse', 'label' => 'Refuse. Share a contact only when that person is supposed to receive that specific quote.', 'correct' => true],
                    ['code' => 'drive', 'label' => 'Upload the list to a shared drive and send them the link.', 'correct' => false],
                ],
            ],
            [
                'code' => 'drawing-public',
                'topic' => 'drawing',
                'prompt' => 'A subcontractor needs a floor plan today. The fastest option on screen is a public link that does not ask anyone to sign in.',
                'explanation' => 'Floor plans and security layouts show how a building is put together. Keep the drawing in approved private storage and share it only with the people who are supposed to see that project.',
                'choices' => [
                    ['code' => 'send', 'label' => 'Use the public link and send it.', 'correct' => false],
                    ['code' => 'later', 'label' => 'Use the public link, then delete it next week.', 'correct' => false],
                    ['code' => 'private', 'label' => 'Keep the drawing in approved private storage and share it only with the people allowed on that project.', 'correct' => true],
                    ['code' => 'photos', 'label' => 'Take photos of the drawing and text them.', 'correct' => false],
                ],
            ],
            [
                'code' => 'drawing-permissions',
                'topic' => 'drawing',
                'prompt' => 'Before you share an NDA drawing with a new installer, what should you check?',
                'explanation' => 'An NDA drawing goes only to people who are allowed on that project. Check the permission, then limit the share to them. A wide copy list multiplies the file.',
                'choices' => [
                    ['code' => 'phone', 'label' => 'That the file opens on your phone.', 'correct' => false],
                    ['code' => 'allowed', 'label' => 'That the installer, or their company, is allowed to see this project, and that the share is limited to them.', 'correct' => true],
                    ['code' => 'filename', 'label' => 'That the file name does not include the word confidential.', 'correct' => false],
                    ['code' => 'cc', 'label' => 'That you copy the whole project team so everyone has a copy.', 'correct' => false],
                ],
            ],
            [
                'code' => 'drawing-upload',
                'topic' => 'drawing',
                'prompt' => 'A drawing is hard to read. An online tool offers to clean up the blueprint if you upload it.',
                'explanation' => 'Uploading a drawing gives that service a copy of the building. Use a tool the company has approved for that kind of file, or ask a coworker for help inside the company system.',
                'choices' => [
                    ['code' => 'upload', 'label' => 'Upload it. The site says files are deleted.', 'correct' => false],
                    ['code' => 'schedule', 'label' => 'Upload a photo of the security door schedule only.', 'correct' => false],
                    ['code' => 'approved', 'label' => 'Do not upload facility drawings, security specs, or NDA files unless the company has approved that tool for those files.', 'correct' => true],
                    ['code' => 'support', 'label' => 'Email the drawing to the tool’s support address so they can clean it up.', 'correct' => false],
                ],
            ],
            [
                'code' => 'drawing-storage',
                'topic' => 'drawing',
                'prompt' => 'You downloaded a facility security spec to finish a quote. Where should the file live when you are done for the day?',
                'explanation' => 'Specs and drawings go back to approved private storage. Remove leftover copies from shared computers and your downloads folder. A personal drive or an unlocked vehicle is an easy place to lose them.',
                'choices' => [
                    ['code' => 'desktop', 'label' => 'On the desktop of a shared job-site computer.', 'correct' => false],
                    ['code' => 'personal', 'label' => 'In a personal cloud drive so you can reach it from home.', 'correct' => false],
                    ['code' => 'project', 'label' => 'In the project’s approved private storage, then remove leftover copies from the shared computer and your downloads folder.', 'correct' => true],
                    ['code' => 'truck', 'label' => 'Printed, and left in the truck for the crew in the morning.', 'correct' => false],
                ],
            ],
            [
                'code' => 'access-mfa',
                'topic' => 'access',
                'prompt' => 'Your phone asks you to approve a sign-in you did not start.',
                'explanation' => 'An unexpected approval prompt means someone may have your password. Deny it, change the password if you can still get in, and tell the company right away.',
                'choices' => [
                    ['code' => 'approve', 'label' => 'Approve it so the prompt goes away.', 'correct' => false],
                    ['code' => 'later', 'label' => 'Approve it and change your password later.', 'correct' => false],
                    ['code' => 'deny', 'label' => 'Deny the prompt. Change your password if you can still sign in, and tell the company right away.', 'correct' => true],
                    ['code' => 'ignore', 'label' => 'Ignore it. Prompts like that clear on their own.', 'correct' => false],
                ],
            ],
            [
                'code' => 'access-password',
                'topic' => 'access',
                'prompt' => 'A coworker is locked out at the job site and asks you to send your password, or a link to your signed-in session, so they can download a drawing.',
                'explanation' => 'A password or a live session is the key to your account. Help them use their own account, or ask the person who manages accounts to grant access.',
                'choices' => [
                    ['code' => 'password', 'label' => 'Send the password this once.', 'correct' => false],
                    ['code' => 'session', 'label' => 'Send a session link and tell them not to change anything.', 'correct' => false],
                    ['code' => 'own', 'label' => 'Do not share the password or the session. Help them use their own account, or ask a person who manages accounts to grant access.', 'correct' => true],
                    ['code' => 'shared', 'label' => 'Sign in on the shared computer and leave it signed in for the crew.', 'correct' => false],
                ],
            ],
            [
                'code' => 'access-lock',
                'topic' => 'access',
                'prompt' => 'You step away from a laptop in the office, a shared trailer, or a job-site display.',
                'explanation' => 'A signed-in screen is an open door to mail, quotes, and drawings. Lock it every time you leave, even for a short time.',
                'choices' => [
                    ['code' => 'open', 'label' => 'Leave it open if you will be back in a few minutes.', 'correct' => false],
                    ['code' => 'turn', 'label' => 'Turn the screen away from the door.', 'correct' => false],
                    ['code' => 'lock', 'label' => 'Lock the screen before you step away, even for a short time.', 'correct' => true],
                    ['code' => 'watch', 'label' => 'Ask the nearest person to watch it, and stay signed in.', 'correct' => false],
                ],
            ],
            [
                'code' => 'access-sign-in-codes',
                'topic' => 'access',
                'prompt' => 'A Super Admin or Administrator wants to turn off sign-in codes because the extra step slows them down.',
                'explanation' => 'Super Admin and Administrator accounts keep sign-in codes on. They turn the codes on before using the rest of the workspace, and they do not turn them off.',
                'choices' => [
                    ['code' => 'off', 'label' => 'Turn the codes off and keep working.', 'correct' => false],
                    ['code' => 'share', 'label' => 'Share one code with the team so anyone can approve a sign-in.', 'correct' => false],
                    ['code' => 'keep', 'label' => 'Keep the codes on. Super Admin and Administrator accounts use them before the rest of the workspace, and the codes stay on.', 'correct' => true],
                    ['code' => 'borrow', 'label' => 'Use a coworker’s signed-in computer so the codes are not needed.', 'correct' => false],
                ],
            ],
            [
                'code' => 'access-idle',
                'topic' => 'access',
                'prompt' => 'You leave the workspace open on a laptop during a meeting. The tab stays open, and the page still checks for new mail in the background.',
                'explanation' => 'The workspace signs you out after a period of inactivity. A quiet tab and background checks do not keep the session alive. When you come back, sign in again.',
                'choices' => [
                    ['code' => 'open', 'label' => 'Leave it open. The background checks keep you signed in.', 'correct' => false],
                    ['code' => 'watch', 'label' => 'Ask someone nearby to watch the screen and stay signed in.', 'correct' => false],
                    ['code' => 'return', 'label' => 'Let the session end. When you return, sign in again. A quiet tab does not keep the session alive.', 'correct' => true],
                    ['code' => 'link', 'label' => 'Send yourself a session link so you can reopen it from your phone without signing in.', 'correct' => false],
                ],
            ],
            [
                'code' => 'access-report',
                'topic' => 'access',
                'prompt' => 'You notice a sign-in alert from a city you are not in, or a new mail-forwarding rule you did not create.',
                'explanation' => 'A strange sign-in or a new forwarding rule is how a quiet break-in continues. Report it immediately and leave the rule in place until the person who handles accounts has seen it.',
                'choices' => [
                    ['code' => 'wait', 'label' => 'Wait to see whether it happens again.', 'correct' => false],
                    ['code' => 'delete', 'label' => 'Delete the alert so the inbox stays tidy.', 'correct' => false],
                    ['code' => 'report', 'label' => 'Report it immediately, and leave the suspicious rule in place until the person who handles accounts has seen it.', 'correct' => true],
                    ['code' => 'personal', 'label' => 'Forward the alert to a personal account as a backup.', 'correct' => false],
                ],
            ],
        ];
    }
}
