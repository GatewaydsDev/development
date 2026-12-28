<?php

use App\Models\User;
use App\Models\UserLevel;
use App\Support\UserLevelCatalog;
use App\Support\UserProcedure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

test('user crud procedure and information view install on postgresql', function () {
    $this->artisan('migrate', [
        '--path' => 'database/migrations/2026_12_21_250000_create_user_crud_objects.php',
    ])->assertSuccessful();
    $this->artisan('migrate', [
        '--path' => 'database/migrations/2026_12_21_260000_encrypt_user_crud_information.php',
    ])->assertSuccessful();

    if (DB::getDriverName() !== 'pgsql') {
        expect(UserProcedure::available())->toBeFalse()
            ->and(UserProcedure::viewAvailable())->toBeFalse();

        return;
    }

    expect(UserProcedure::available())->toBeTrue()
        ->and(UserProcedure::viewAvailable())->toBeTrue();

    UserLevelCatalog::seed();
    $levelId = (int) UserLevel::query()->where('name', UserLevel::JOURNEY_EMPLOYEE)->value('id');

    $id = UserProcedure::call(UserProcedure::INSERT, null, [
        'name' => 'Procedure User',
        'email' => 'procedure-user@example.com',
        'password' => Hash::make('Gateway-Pass1!'),
        'level_id' => $levelId,
        'role' => 'journey_employee',
        'date_of_birth' => '03/15/1990',
        'emails' => [
            ['email' => 'procedure-user@example.com', 'is_primary' => true],
            ['email' => 'procedure.alt@example.com', 'is_primary' => false],
        ],
        'phones' => [
            ['country' => 'US', 'phone' => '9735550100', 'is_primary' => true],
        ],
    ]);

    UserProcedure::prepareKey();
    $row = DB::table('v_user_information')->where('id', $id)->first();
    $emails = json_decode((string) $row->contact_emails, true, 512, JSON_THROW_ON_ERROR);
    $phones = json_decode((string) $row->contact_phones, true, 512, JSON_THROW_ON_ERROR);
    $cipher = DB::table('user_secure_records')->where('user_id', $id)->value('payload');

    expect($row)->not->toBeNull()
        ->and($row->name)->toBe('Procedure User')
        ->and($row->date_of_birth_on)->toBe('03/15/1990')
        ->and($emails)->toHaveCount(2)
        ->and($phones)->toHaveCount(1)
        ->and($phones[0]['phone'])->toBe('9735550100')
        ->and((string) $cipher)->not->toContain('Procedure User')
        ->and((string) $cipher)->not->toContain('procedure-user@example.com');

    UserProcedure::call(UserProcedure::UPDATE, $id, [
        'name' => 'Procedure User Updated',
        'email' => 'procedure-user@example.com',
        'level_id' => $levelId,
        'role' => 'journey_employee',
        'date_of_birth' => '04/01/1991',
        'emails' => [
            ['email' => 'procedure-user@example.com', 'is_primary' => true],
        ],
        'phones' => [
            ['country' => 'US', 'phone' => '9735550199', 'is_primary' => true],
        ],
    ]);

    UserProcedure::prepareKey();
    $updated = DB::table('v_user_information')->where('id', $id)->first();
    expect($updated->name)->toBe('Procedure User Updated')
        ->and($updated->date_of_birth_on)->toBe('04/01/1991');

    UserProcedure::call(UserProcedure::ARCHIVE, $id);

    expect(User::withTrashed()->find($id)?->trashed())->toBeTrue()
        ->and(DB::table('user_emails')->where('user_id', $id)->whereNull('deleted_at')->exists())->toBeFalse();
});
