<?php

use Illuminate\Support\Facades\DB;

test('pgcrypto item objects install only on postgresql', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_21_003700_create_pgcrypto_items_objects.php',
        ])->assertSuccessful();

        expect(DB::getSchemaBuilder()->hasTable('items'))->toBeFalse();

        return;
    }

    $this->artisan('migrate', [
        '--path' => 'database/migrations/2026_12_21_003700_create_pgcrypto_items_objects.php',
    ])->assertSuccessful();

    expect(DB::selectOne("select 1 as present from pg_proc where proname = 'sp_manage_item'"))->not->toBeNull()
        ->and(DB::selectOne("select 1 as present from information_schema.views where table_name = 'v_items_decrypted'"))->not->toBeNull();

    $key = 'test-items-key';
    DB::statement("SELECT set_config('app.encryption_key', ?, false)", [$key]);

    $insert = DB::selectOne(
        'CALL sp_manage_item(?::smallint, ?::jsonb, NULL, ?)',
        [
            1,
            json_encode([
                'name' => 'Lobby closer',
                'owner_email' => 'owner@example.com',
                'category_name' => 'Hardware',
                'item_date' => '12/21/2026',
                'details' => ['finish' => 'satin chrome', 'fire_rated' => true],
                'notes' => [
                    ['note_body' => 'Measure the header before install.', 'noted_at' => '12/20/2026'],
                ],
            ], JSON_THROW_ON_ERROR),
            $key,
        ],
    );

    $id = (int) $insert->p_id;
    $row = DB::table('v_items_decrypted')->where('id', $id)->first();

    expect($row)->not->toBeNull()
        ->and($row->name)->toBe('Lobby closer')
        ->and($row->item_date)->toBe('12/21/2026')
        ->and($row->category_name)->toBe('Hardware');

    $notes = json_decode((string) $row->notes, true, 512, JSON_THROW_ON_ERROR);
    expect($notes)->toHaveCount(1)
        ->and($notes[0]['noted_at'])->toBe('12/20/2026');

    DB::select(
        'CALL sp_manage_item(?::smallint, ?::jsonb, ?, ?)',
        [
            2,
            json_encode([
                'name' => 'Lobby closer, revised',
                'item_date' => '12/22/2026',
                'notes' => [
                    ['id' => $notes[0]['id'], 'note_body' => 'Header measurement confirmed.', 'noted_at' => '12/22/2026'],
                ],
            ], JSON_THROW_ON_ERROR),
            $id,
            $key,
        ],
    );

    $updated = DB::table('v_items_decrypted')->where('id', $id)->first();
    expect($updated->name)->toBe('Lobby closer, revised')
        ->and($updated->item_date)->toBe('12/22/2026');

    DB::select(
        'CALL sp_manage_item(?::smallint, ?::jsonb, ?, ?)',
        [3, '{}', $id, $key],
    );

    expect(DB::table('v_items_decrypted')->where('id', $id)->exists())->toBeFalse()
        ->and(DB::table('items')->where('id', $id)->where('is_deleted', true)->exists())->toBeTrue();
});
