<?php

use App\Models\User;
use App\Models\UserLevel;

test('only a super administrator can open user levels', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $admin = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($admin)
        ->get(route('admin.user-levels.index'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.user-levels.store'), [
            'name' => 'Field Lead',
            'kind' => 'category',
            'permission_mode' => 'default',
        ])
        ->assertForbidden();
});

test('a super administrator can add update and remove categories and subcategories', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $superAdmin = User::factory()->create(['level_id' => $superAdminLevel->id]);

    $this->actingAs($superAdmin)
        ->post(route('admin.user-levels.store'), [
            'name' => 'Field Lead',
            'kind' => 'category',
            'permission_mode' => 'override',
            'grant_mobile' => true,
            'permissions' => ['view-dashboard' => true],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $category = UserLevel::query()->where('name', 'Field Lead')->firstOrFail();

    expect($category->parent_id)->toBeNull()
        ->and($category->permissionMode())->toBe('override')
        ->and($category->hasPermission('view-dashboard'))->toBeTrue();

    $this->actingAs($superAdmin)
        ->post(route('admin.user-levels.store'), [
            'name' => 'Field Viewer',
            'kind' => 'subcategory',
            'parent_uuid' => $category->uuid,
            'permission_mode' => 'override',
            'grant_mobile' => false,
            'permissions' => ['view-dashboard' => true],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $subcategory = UserLevel::query()->where('name', 'Field Viewer')->firstOrFail();

    expect($subcategory->parent_id)->toBe($category->id)
        ->and($subcategory->hasPermission('view-dashboard'))->toBeTrue()
        ->and($subcategory->hasPermission('view-projects'))->toBeFalse()
        ->and($subcategory->hasMobilePermission('view-dashboard'))->toBeFalse();

    $this->actingAs($superAdmin)
        ->get(route('admin.user-levels.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/UserLevels/Index')
            ->where('levels', fn ($levels) => collect($levels)->contains(
                fn (array $level): bool => $level['name'] === 'Field Lead'
                    && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', (string) $level['created_on']) === 1
                    && collect($level['children'])->contains(
                        fn (array $child): bool => $child['name'] === 'Field Viewer'
                            && $child['kind'] === 'subcategory'
                            && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', (string) $child['created_on']) === 1,
                    ),
            )));

    $this->actingAs($superAdmin)
        ->patch(route('admin.user-levels.update', $subcategory), [
            'name' => 'Field Viewer',
            'kind' => 'subcategory',
            'parent_uuid' => $category->uuid,
            'permission_mode' => 'override',
            'permissions' => ['view-dashboard' => false],
        ])
        ->assertSessionHasErrors('permissions');

    expect($subcategory->fresh()->hasPermission('view-dashboard'))->toBeTrue();

    $this->actingAs($superAdmin)
        ->post(route('admin.user-levels.store'), [
            'name' => UserLevel::EMPLOYEE,
            'kind' => 'category',
            'permission_mode' => 'default',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(UserLevel::query()->where('name', UserLevel::EMPLOYEE)->firstOrFail()->permissionMode())->toBe('default');

    $this->actingAs($superAdmin)
        ->post(route('admin.user-levels.store'), [
            'name' => 'Field Helper',
            'kind' => 'subcategory',
            'parent_uuid' => $category->uuid,
            'permission_mode' => 'override',
            'grant_mobile' => true,
            'permissions' => [
                'view-dashboard' => true,
                'view-projects' => true,
            ],
            'return_to' => $category->uuid,
        ])
        ->assertRedirect(route('admin.user-levels.index'))
        ->assertSessionHas('success');

    $helper = UserLevel::query()->where('name', 'Field Helper')->firstOrFail();

    expect($helper->parent_id)->toBe($category->id)
        ->and($helper->hasPermission('view-dashboard'))->toBeTrue()
        ->and($helper->hasPermission('view-projects'))->toBeTrue()
        ->and($helper->hasPermission('view-bids'))->toBeFalse()
        ->and($helper->hasMobilePermission('view-projects'))->toBeTrue();

    $this->actingAs($superAdmin)
        ->get(route('admin.user-levels.edit', $category))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('children', fn ($children) => collect($children)->pluck('name')->sort()->values()->all() === ['Field Helper', 'Field Viewer']));

    $this->actingAs($superAdmin)
        ->delete(route('admin.user-levels.destroy', $category))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(UserLevel::query()->whereKey($category->id)->exists())->toBeTrue();

    $this->actingAs($superAdmin)
        ->delete(route('admin.user-levels.destroy', $subcategory))
        ->assertRedirect()
        ->assertSessionHas('success');

    $helper = UserLevel::query()->where('name', 'Field Helper')->firstOrFail();

    $this->actingAs($superAdmin)
        ->delete(route('admin.user-levels.destroy', $helper))
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($superAdmin)
        ->delete(route('admin.user-levels.destroy', $category))
        ->assertRedirect()
        ->assertSessionHas('success');
});
