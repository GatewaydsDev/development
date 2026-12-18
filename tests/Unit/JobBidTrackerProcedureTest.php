<?php

use App\Support\JobBidTrackerProcedure;

test('job bid procedures reuse one routine for insert update and delete', function () {
    expect(JobBidTrackerProcedure::INSERT)->toBe(1)
        ->and(JobBidTrackerProcedure::UPDATE)->toBe(2)
        ->and(JobBidTrackerProcedure::DELETE)->toBe(3);

    foreach (JobBidTrackerProcedure::procedures() as $procedure => $table) {
        $sql = JobBidTrackerProcedure::procedure($procedure, $table);

        expect($sql)->toContain('IN "pType" integer')
            ->and($sql)->toContain('IF "pType" = 3 THEN')
            ->and($sql)->toContain('IF "pType" = 1 THEN')
            ->and($sql)->toContain('pId is required when pType is 2 (update).')
            ->and($sql)->toContain($table);
    }

    expect(array_keys(JobBidTrackerProcedure::views()))->toBe([
        'v_job_bid_jobs',
        'v_job_bid_versions',
        'v_job_lost_bids',
        'v_job_on_hold_bids',
    ]);
});
