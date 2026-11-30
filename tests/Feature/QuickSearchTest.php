<?php

use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;

test('a quick search finds a supplier and opens that contact', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create(['level_id' => $level->id]);
    $supplier = ContactDirectoryContact::create([
        'first_name' => 'Ada',
        'last_name' => 'Krieger',
        'contact_type' => 'supplier',
        'supplier_name' => 'Krieger Specialty',
        'owner_id' => $admin->id,
    ]);
    ContactDirectoryContact::create([
        'first_name' => 'Buyer',
        'contact_type' => 'customer',
        'supplier_name' => 'Krieger Specialty',
        'owner_id' => $admin->id,
    ]);
    $project = Project::create([
        'name' => 'Krieger lab',
        'project_number' => 'P-42',
        'priority' => 'normal',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)->getJson(route('admin.quick-search', ['type' => 'suppliers', 'q' => 'Krieger']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.title', 'Krieger Specialty')
        ->assertJsonPath('results.0.href', route('contact-directory.contacts.show', $supplier));

    $this->actingAs($admin)->getJson(route('admin.quick-search', ['type' => 'projects', 'q' => 'P-42']))
        ->assertOk()
        ->assertJsonPath('results.0.title', 'Krieger lab')
        ->assertJsonPath('results.0.href', route('admin.projects.show', $project));
});

test('a quick search stays inside the records that person can open', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::VISITOR]);
    $visitor = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($visitor)->getJson(route('admin.quick-search', ['type' => 'suppliers', 'q' => 'Krieger']))
        ->assertForbidden();
});
