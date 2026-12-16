<?php

use App\Models\User;
use App\Models\UserLevel;
use App\Services\Database\DatabaseSetup;
use App\Services\UserActivityLogger;
use App\Support\ApplicationDatabase;
use App\Support\ProtectedTables;
use Illuminate\Support\Facades\DB;

function databaseAdministrator(): User
{
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);

    return User::factory()->create([
        'name' => 'Ricardo Scarpim',
        'email' => User::PRIVATE_ACCOUNT_EMAIL,
        'level_id' => $level->id,
    ]);
}

test('schema setup does not write activity for an account that is not in the new database', function () {
    $user = databaseAdministrator();
    $previous = DB::getDefaultConnection();
    DB::setDefaultConnection('gateway_setup');

    try {
        $activity = app(UserActivityLogger::class)->log(
            $user,
            'permission_changed',
            'changed access for user level',
        );
    } finally {
        DB::setDefaultConnection($previous);
    }

    expect($activity)->toBeNull();
});

test('a clean start keeps the account tables', function () {
    expect(DatabaseSetup::preservedTables())->toBe(ProtectedTables::names())
        ->and(ProtectedTables::contains('users'))->toBeTrue()
        ->and(ProtectedTables::contains('app_settings'))->toBeTrue()
        ->and(ProtectedTables::contains('sam_gov_opportunities'))->toBeTrue()
        ->and(ProtectedTables::contains('projects'))->toBeFalse();
});

test('a missing database message is recognized without treating a missing table as a missing database', function () {
    expect(ApplicationDatabase::isMissingMessage('SQLSTATE[08006] [7] FATAL: database "gateway" does not exist'))->toBeTrue()
        ->and(ApplicationDatabase::isMissingMessage("SQLSTATE[HY000] [1049] Unknown database 'gateway'"))->toBeTrue()
        ->and(ApplicationDatabase::isMissingMessage('SQLSTATE[42P01]: relation "user_presence_devices" does not exist'))->toBeFalse();
});

test('the database screen is limited to Ricardo', function () {
    $this->get(route('admin.database.edit'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('admin.database.edit'))
        ->assertForbidden();

    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $otherAdmin = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($otherAdmin)
        ->get(route('admin.database.edit'))
        ->assertForbidden();

    $this->actingAs(User::factory()->create(['is_master' => true]))
        ->get(route('admin.database.edit'))
        ->assertForbidden();

    $owner = User::factory()->create([
        'name' => 'Ricardo',
        'email' => 'email@email.com',
        'is_master' => true,
        'level_id' => $level->id,
    ]);

    $this->actingAs($owner)
        ->get(route('admin.database.edit'))
        ->assertOk();

    $this->actingAs(databaseAdministrator())
        ->get(route('admin.database.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Database/Edit')
            ->has('current')
            ->has('extensions')
            ->missing('current.password')
            ->where('extensions.pgsql', true)
            ->where('auth.can.manageDatabase', true)
            ->where('recovery', false)
            ->where('databaseMissing', false));
});

test('a missing application database opens the database screen on this computer', function () {
    $this->mock(ApplicationDatabase::class, function ($mock) {
        $mock->shouldReceive('missing')->andReturn(true);
    });

    $this->get(route('login'))
        ->assertRedirect(route('admin.database.edit'));

    $this->get(route('admin.database.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Database/Edit')
            ->where('recovery', true)
            ->where('databaseMissing', true));
});

test('a missing application database stays closed from another computer', function () {
    $this->mock(ApplicationDatabase::class, function ($mock) {
        $mock->shouldReceive('missing')->andReturn(true);
    });

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])
        ->get(route('login'))
        ->assertStatus(503);
});

test('testing a connection while the application database is missing stays on the form', function () {
    config(['cache.default' => 'database']);

    $this->mock(ApplicationDatabase::class, function ($mock) {
        $mock->shouldReceive('missing')->andReturn(true);
    });

    $this->withUnencryptedCookie(ApplicationDatabase::RECOVERY_COOKIE, '1')
        ->from(route('admin.database.edit'))
        ->post(route('admin.database.test'), [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '1',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => 'hidden-screen-password',
        ])
        ->assertRedirect(route('admin.database.edit'))
        ->assertSessionHasErrors('database');
});

test('recovery signs in the master super administrator saved in the database', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $owner = User::factory()->create([
        'name' => 'Ricardo',
        'email' => 'email@email.com',
        'is_master' => true,
        'level_id' => $level->id,
    ]);

    $this->withUnencryptedCookie(ApplicationDatabase::RECOVERY_COOKIE, '1')
        ->get(route('admin.database.enter'))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($owner);
});

test('finishing a database switch opens the dashboard for that account', function () {
    $admin = databaseAdministrator();

    $this->withUnencryptedCookie(ApplicationDatabase::RECOVERY_COOKIE, '1')
        ->get(route('admin.database.enter'))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($admin);
});

test('a signed-in database manager leaves for the dashboard after the switch', function () {
    $this->actingAs(databaseAdministrator())
        ->get(route('admin.database.enter'))
        ->assertRedirect(route('dashboard'));
});

test('the local recovery cookie can finish creating the database after it exists', function () {
    $this->withUnencryptedCookie(ApplicationDatabase::RECOVERY_COOKIE, '1')
        ->get(route('admin.database.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('recovery', true)
            ->where('databaseMissing', false));
});

test('applying migrations does not require a backup confirmation', function () {
    $this->mock(DatabaseSetup::class, function ($mock): void {
        $mock->shouldReceive('keep')->andReturn([
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '5432',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => '',
        ]);
        $mock->shouldReceive('settings')->andReturn([
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '5432',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => '',
        ]);
        $mock->shouldReceive('audit');
        $mock->shouldReceive('prepare')->once()->andReturn(['Schema migrations are applied.']);
    });

    $this->actingAs(databaseAdministrator())
        ->from(route('admin.database.edit'))
        ->post(route('admin.database.prepare'), [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '5432',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => '',
        ])
        ->assertRedirect(route('admin.database.edit'))
        ->assertSessionHas('success', 'The database is ready.')
        ->assertSessionDoesntHaveErrors();
});

test('a clean start still requires a backup confirmation', function () {
    $this->actingAs(databaseAdministrator())
        ->post(route('admin.database.prepare'), [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '5432',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => '',
            'clean' => true,
        ])
        ->assertSessionHasErrors('backup_confirmed');
});

test('a clean start requires the confirmation word', function () {
    $this->actingAs(databaseAdministrator())
        ->post(route('admin.database.prepare'), [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '5432',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => 'hidden-screen-password',
            'clean' => true,
            'replace' => true,
            'backup_confirmed' => true,
            'confirmation' => 'no',
        ])
        ->assertSessionHasErrors('confirmation');
});

test('replacing saved rows from the screen requires the confirmation word', function () {
    $this->actingAs(databaseAdministrator())
        ->post(route('admin.database.prepare'), [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '5432',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => 'hidden-screen-password',
            'copy' => true,
            'replace' => true,
            'backup_confirmed' => true,
            'confirmation' => 'no',
        ])
        ->assertSessionHasErrors('confirmation');
});

test('a connection attempt keeps the typed postgresql fields after a refresh', function () {
    $password = 'hidden-screen-password';

    $this->actingAs(databaseAdministrator())
        ->post(route('admin.database.test'), [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '1',
            'database' => 'dbgateway',
            'username' => 'doadmin',
            'password' => $password,
        ]);

    $this->post(route('admin.database.test'), [
        'driver' => 'pgsql',
        'host' => '127.0.0.1',
        'port' => '1',
        'database' => 'dbgateway',
        'username' => 'doadmin',
        'password' => '',
    ]);

    expect(session('database_form.password'))->toBe($password);

    $this->get(route('admin.database.edit'))
        ->assertOk()
        ->assertDontSee($password)
        ->assertInertia(fn ($page) => $page
            ->where('selected', 'pgsql')
            ->where('connections.pgsql.host', '127.0.0.1')
            ->where('connections.pgsql.port', '1')
            ->where('connections.pgsql.database', 'dbgateway')
            ->where('connections.pgsql.username', 'doadmin')
            ->where('passwords.pgsql', true));
});

test('a failed connection from the screen does not reveal the password', function () {
    $password = 'hidden-screen-password';

    $this->actingAs(databaseAdministrator())
        ->from(route('admin.database.edit'))
        ->post(route('admin.database.test'), [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '1',
            'database' => 'gateway',
            'username' => 'postgres',
            'password' => $password,
        ])
        ->assertSessionHasErrors('database');

    expect(session('errors')->get('database')[0])->not->toContain($password);
});
