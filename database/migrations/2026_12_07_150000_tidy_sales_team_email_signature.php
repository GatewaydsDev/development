<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('contact_directory_email_templates')) {
            return;
        }

        DB::table('contact_directory_email_templates')
            ->where('name', 'Sales team material-only pricing request')
            ->whereNull('deleted_at')
            ->update([
                'body' => $this->body(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // The previous signature layout is not restored.
    }

    private function body(): string
    {
        return <<<'HTML'
<p>Hello Sales / Estimating Team,</p>
<p>[Optional Referral Line: [Referrer name] at [Referrer company] recommended we reach out to you. Delete this line if there is no referral.]</p>
<p>{{company_name}} is a Pennsylvania-based commercial and specialty door supply and installation contractor. We are looking to establish a long-term purchasing relationship for [conventional / specialty] commercial doors and frames.</p>
<p>We currently have a project requiring material-only pricing:</p>
<p>{{project_name}} – {{project_address}} ([Drawing / Addendum Reference, e.g., Sheet A6.3, Addendum 4])</p>
<ul>
<li>Scope &amp; Quantities: [Openings and door leaves, e.g., 39 hollow-metal frame openings accommodating 44 wood door leaves]</li>
<li>Fire Ratings: [Ratings for each opening, e.g., 21 openings at 20-min, 6 at 90-min, 12 non-rated]</li>
<li>Specs &amp; Notes: Typical leaves are [1-3/4&quot;] thick. [Notes, e.g., please quote frames and wood doors separately; no steel substitution for wood leaves; quantities subject to latest addenda.]</li>
</ul>
<p>{{company_name}} will handle installation, and finish hardware is [being sourced separately / included in this request].</p>
<p>Could you confirm if you can support these quantities and provide:</p>
<ol>
<li>Contractor material-only pricing</li>
<li>Freight costs to [the project site / our warehouse]</li>
<li>Current manufacturing lead times</li>
<li>Account setup requirements and payment terms</li>
</ol>
<p>Please let us know what architectural schedules, specifications, or addenda you need to prepare a formal quotation. Our pricing target is [Target date], so an indication of availability and turnaround by [Response deadline] would be greatly appreciated.</p>
<p>We look forward to working with you.</p>
<p>Thank you,</p>
<p><strong>{{current_user_name}}</strong></p>
<p>{{user_title}} | {{company_name}}</p>
<p>{{company_address}}</p>
<p>{{user_phone}} · {{user_email}}</p>
<p>{{company_website}}</p>
HTML;
    }
};
