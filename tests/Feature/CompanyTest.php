<?php

use App\Models\Company;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('administrators can view the company page', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create(['level_id' => $level->id]);

    Company::create([
        'name' => 'Gateway Door Systems',
        'speciality' => 'Specialized door systems',
        'phone_number' => '555-1000',
        'contact_phone_number' => '555-2000',
    ]);

    $this->actingAs($user)
        ->get(route('admin.company.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Company/Show')
            ->where('company.name', 'Gateway Door Systems')
            ->where('company.speciality', 'Specialized door systems')
            ->where('company.contact_phone_number', '555-2000')
            ->where('company.logo_url', null)
        );
});

test('users without company access cannot view the company page', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->get(route('admin.company.show'))
        ->assertForbidden();
});

test('administrators can create the company record', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->post(route('admin.company.store'), [
            'name' => 'Gateway Door Systems',
            'speciality' => 'Specialized door systems',
            'legal_name' => 'Gateway Door Systems LLC',
            'email' => 'info@gatewaydoors.test',
            'phone_number' => '555-1000',
            'contact_phone_number' => '555-2000',
            'address_line_1' => '100 Industrial Way',
            'city' => 'Miami',
            'state' => 'FL',
            'postal_code' => '33101',
            'country' => 'USA',
            'website_url' => 'https://gatewaydoors.test',
            'contact_url' => 'https://gatewaydoors.test/contact',
            'notes' => 'Primary company profile.',
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.company.show', absolute: false));

    $this->assertDatabaseHas('companies', [
        'name' => 'Gateway Door Systems',
        'speciality' => 'Specialized door systems',
        'contact_phone_number' => '555-2000',
    ]);
});

test('administrators can update the company record', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $company = Company::create([
        'name' => 'Gateway Door Systems',
        'contact_phone_number' => '555-2000',
    ]);

    $this->actingAs($user)
        ->patch(route('admin.company.update', $company), [
            'name' => 'Gateway Door Systems Updated',
            'speciality' => 'Custom commercial doors',
            'legal_name' => 'Gateway Door Systems LLC',
            'email' => 'service@gatewaydoors.test',
            'phone_number' => '555-3000',
            'contact_phone_number' => '555-4000',
            'address_line_1' => '200 Industrial Way',
            'address_line_2' => 'Suite 10',
            'city' => 'Orlando',
            'state' => 'FL',
            'postal_code' => '32801',
            'country' => 'USA',
            'website_url' => 'https://gatewaydoors.test',
            'contact_url' => 'https://gatewaydoors.test/contact',
            'notes' => 'Updated company profile.',
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.company.show', absolute: false));

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'name' => 'Gateway Door Systems Updated',
        'speciality' => 'Custom commercial doors',
        'contact_phone_number' => '555-4000',
    ]);
});

test('company speciality is optional and limited to 255 characters', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $company = Company::create(['name' => 'Company', 'speciality' => 'Original speciality']);

    $this->actingAs($user)->patch(route('admin.company.update', $company), [
        'name' => 'Company', 'speciality' => str_repeat('x', 256),
    ])->assertSessionHasErrors('speciality');
    expect($company->fresh()->speciality)->toBe('Original speciality');
    $this->patch(route('admin.company.update', $company), [
        'name' => 'Company', 'speciality' => str_repeat('x', 255),
    ])->assertSessionHasNoErrors();
    expect($company->fresh()->speciality)->toBe(str_repeat('x', 255));
    $this->patch(route('admin.company.update', $company), [
        'name' => 'Company', 'speciality' => '',
    ])->assertSessionHasNoErrors();
    expect($company->fresh()->speciality)->toBeNull();
});

test('administrators can upload a company logo', function () {
    Storage::fake('public');

    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $logo = UploadedFile::fake()->image('gateway-logo.png', 400, 200);

    $this->actingAs($user)
        ->post(route('admin.company.store'), [
            'name' => 'Gateway Door Systems',
            'is_active' => true,
            'logo' => $logo,
        ])
        ->assertRedirect(route('admin.company.show', absolute: false));

    $company = Company::firstOrFail();

    expect($company->logo_path)->not->toBeNull();
    expect(Storage::disk('public')->exists($company->logo_path))->toBeTrue();
});

test('administrators can replace and remove a company logo', function () {
    Storage::fake('public');

    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $company = Company::create([
        'name' => 'Gateway Door Systems',
        'logo_path' => UploadedFile::fake()
            ->image('old-logo.png')
            ->store('company-logos', 'public'),
    ]);
    $oldLogoPath = $company->logo_path;

    $this->actingAs($user)
        ->post(route('admin.company.update', $company), [
            'name' => 'Gateway Door Systems',
            'is_active' => true,
            'logo' => UploadedFile::fake()->image('new-logo.webp', 400, 200),
        ])
        ->assertRedirect(route('admin.company.show', absolute: false));

    $company->refresh();

    expect(Storage::disk('public')->exists($oldLogoPath))->toBeFalse();
    expect(Storage::disk('public')->exists($company->logo_path))->toBeTrue();

    $newLogoPath = $company->logo_path;

    $this->actingAs($user)
        ->post(route('admin.company.update', $company), [
            'name' => 'Gateway Door Systems',
            'is_active' => true,
            'remove_logo' => true,
        ])
        ->assertRedirect(route('admin.company.show', absolute: false));

    $company->refresh();

    expect($company->logo_path)->toBeNull();
    expect(Storage::disk('public')->exists($newLogoPath))->toBeFalse();
});

test('company gates separate view, add, update and delete', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $viewer = User::factory()->create(['level_id' => $level->id]);
    $viewer->forceFill([
        'permission_overrides' => [
            'view-company' => true,
            'create-company' => false,
            'update-company' => false,
            'delete-company' => false,
        ],
    ])->save();
    $company = Company::create(['name' => 'Gateway Door Systems']);

    $this->actingAs($viewer)->get(route('admin.company.show'))->assertOk();
    $this->actingAs($viewer)->post(route('admin.company.store'), ['name' => 'Other'])->assertForbidden();
    $this->actingAs($viewer)->patch(route('admin.company.update', $company), ['name' => 'Other'])->assertForbidden();
    $this->actingAs($viewer)->delete(route('admin.company.destroy', $company))->assertForbidden();
    expect($company->fresh()->name)->toBe('Gateway Door Systems');

    $editor = User::factory()->create(['level_id' => $level->id]);
    $editor->forceFill([
        'permission_overrides' => [
            'view-company' => true,
            'update-company' => true,
            'delete-company' => true,
        ],
    ])->save();

    $this->actingAs($editor)->patch(route('admin.company.update', $company), [
        'name' => 'Gateway Updated',
        'is_active' => true,
    ])->assertRedirect();
    $this->actingAs($editor)->delete(route('admin.company.destroy', $company))->assertRedirect();
    expect(Company::query()->find($company->id))->toBeNull();
});
