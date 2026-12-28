<?php

namespace App\Support;

/**
 * Records the database screen must not drop, truncate, or replace.
 *
 * User defaults are rows in app_settings (user_defaults.password, user_defaults.level_id,
 * user_defaults.language_id). There is no user_defaults table. user_defaults_overview is a view.
 * Access permissions live in config/access.php and on users and user_levels. There is no roles table.
 * The signed-in theme is users.dashboard_theme. There is no themes table.
 * Account profile rows are users, user_emails, and user_phones. user_profile_overview is a view.
 * languages stays because users and user levels reference it.
 */
class ProtectedTables
{
    /**
     * @return array<string, list<string>>
     */
    public static function groups(): array
    {
        return [
            'Accounts' => ['users', 'user_emails', 'user_phones', 'password_reset_tokens', 'password_histories', 'password_reset_challenges'],
            'User defaults' => ['app_settings', 'languages'],
            'Access control' => ['user_levels'],
            'Activity log' => ['user_activities', 'user_activity_archives', 'user_login_logs'],
            'Company settings' => ['companies'],
            'Government opportunities' => ['sam_gov_opportunities'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        $names = ['migrations'];

        foreach (self::groups() as $tables) {
            foreach ($tables as $table) {
                $names[] = $table;
            }
        }

        return $names;
    }

    public static function contains(string $table): bool
    {
        return in_array($table, self::names(), true);
    }
}
