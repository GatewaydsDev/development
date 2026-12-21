<?php

namespace App\Support;

class GateKeyReport
{
    /**
     * Current Gate keys stay in place. Legacy names remain aliases in code.
     *
     * @return array{kept: list<string>, renamed: array<string, string>, removed: list<string>}
     */
    public static function diff(): array
    {
        $kept = array_values(array_unique([
            ...array_keys(config('access.permissions', [])),
            'view-government-opportunities',
            'correct-records',
            'manage-user-levels',
        ]));

        return [
            'kept' => $kept,
            'renamed' => [
                'Super Administrator' => 'Super Admin',
                'Client View' => 'Client Viewer',
                'Client' => 'Client Viewer',
                'Client Manager' => 'Client Coordinator',
                'Client Project Manager' => 'Client Coordinator',
                'Client Coordinator / PM' => 'Client Coordinator',
                'Client Administrator' => 'Client Admin',
                'Client Approver / Admin' => 'Client Admin',
                'Office Administrator' => 'Administrator',
                'Employee' => 'Journey Employee',
                'Field Technician / Installer' => 'Journey Employee',
            ],
            'removed' => [],
        ];
    }
}
