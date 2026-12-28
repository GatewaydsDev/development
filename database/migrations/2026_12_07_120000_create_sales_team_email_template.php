<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('contact_directory_email_templates')) {
            return;
        }

        $ownerId = DB::table('users')
            ->where('is_master', true)
            ->orWhereRaw('LOWER(role) in (?, ?)', ['super_admin', 'super_administrator'])
            ->orderBy('id')
            ->value('id');

        if ($ownerId === null) {
            return;
        }

        $name = 'Sales team material-only pricing request';

        if (DB::table('contact_directory_email_templates')->where('name', $name)->whereNull('deleted_at')->exists()) {
            return;
        }

        $body = <<<'HTML'
<p>Hello Sales / Estimating Team,</p>
<p>[Referrer name] at [Referrer company] recommended we reach out to you. Delete this line if there is no referral.</p>
<p>{{company_name}} is a Pennsylvania-based commercial and specialty door supply and installation contractor. We are looking to establish a long-term purchasing relationship for [conventional or specialty] commercial doors and frames.</p>
<p>We currently have [one or two] project(s) requiring material-only pricing:</p>
<p><strong>{{project_name}} – {{project_address}} ([Drawing or addendum])</strong></p>
<ul>
<li>Scope &amp; Quantities: [Openings and door leaves]</li>
<li>Fire Ratings: [Ratings for each opening]</li>
<li>Specs &amp; Notes: Typical leaves are 1-3/4&quot; thick. [Notes]</li>
</ul>
<p><strong>[Second project name] – [City, State] ([Drawing or addendum]). Delete this project if you are quoting only one.</strong></p>
<ul>
<li>Scope &amp; Quantities: [Openings and door leaves]</li>
<li>Fire Ratings: [Ratings for each opening]</li>
<li>Specs &amp; Notes: Typical leaves are 1-3/4&quot; thick. [Notes, including whether quantities can change with the latest addenda.]</li>
</ul>
<p>{{company_name}} will handle installation, and finish hardware is [being sourced separately or included in this request].</p>
<p>Could you confirm if you can support these quantities and provide:</p>
<ol>
<li>Contractor material-only pricing</li>
<li>Freight costs to [the project site or our warehouse]</li>
<li>Current manufacturing lead times</li>
<li>Account setup requirements and payment terms</li>
</ol>
<p>Please let us know what architectural schedules, specifications, or addenda you need to prepare a formal quotation. Our pricing target is [Target date], so an indication of availability and turnaround by [Response deadline] would be greatly appreciated.</p>
<p>We look forward to working with you.</p>
<p>Thank you,</p>
<p>{{current_user_name}}<br>{{user_title}} | {{company_name}}<br>{{company_address}}<br>{{user_phone}}<br>{{user_email}}<br>{{company_website}}</p>
HTML;

        DB::table('contact_directory_email_templates')->insert([
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'category' => 'Sales team',
            'subject' => 'Material-Only Quote Request: {{project_name}} – {{company_name}}',
            'body' => $body,
            'is_active' => true,
            'owner_id' => $ownerId,
            'visibility' => 'supplier_request',
            'is_system' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('contact_directory_email_templates')) {
            return;
        }

        DB::table('contact_directory_email_templates')
            ->where('name', 'Sales team material-only pricing request')
            ->delete();
    }
};
