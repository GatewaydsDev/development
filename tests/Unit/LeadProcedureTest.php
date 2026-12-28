<?php

use App\Support\LeadProcedure;

test('lead procedure uses pType 1 insert 2 update and 3 delete', function () {
    $sql = file_get_contents(dirname(__DIR__, 2).'/database/scripts/lead_crud.sql');

    expect(LeadProcedure::INSERT)->toBe(1)
        ->and(LeadProcedure::UPDATE)->toBe(2)
        ->and(LeadProcedure::DELETE)->toBe(3)
        ->and($sql)->toContain('CREATE OR REPLACE PROCEDURE sp_manage_lead(IN "pType" INTEGER, INOUT "pId" BIGINT, IN "pPayload" JSONB)')
        ->and($sql)->toContain('IF "pType" = 1 THEN')
        ->and($sql)->toContain('IF "pType" = 3 THEN')
        ->and($sql)->toContain('pId is required when pType is 2 (update).')
        ->and($sql)->toContain('CREATE VIEW lead_listing AS')
        ->and($sql)->toContain('CREATE VIEW lead_form AS')
        ->and($sql)->toContain('AS details')
        ->and($sql)->toContain('AS reminders')
        ->and($sql)->toContain('AS request_items')
        ->and($sql)->toContain('AS approved');
});
