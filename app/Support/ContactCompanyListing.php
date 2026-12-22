<?php

namespace App\Support;

use App\Models\ContactDirectory\ContactCompany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ContactCompanyListing
{
    public const VIEW = 'contact_company_listing';

    public static function viewAvailable(): bool
    {
        try {
            $driver = DB::getDriverName();

            if ($driver === 'sqlite') {
                return DB::selectOne(
                    "select 1 as found from sqlite_master where type = 'view' and name = ? limit 1",
                    [self::VIEW],
                ) !== null;
            }

            if ($driver === 'pgsql') {
                return DB::selectOne(
                    'select 1 as found from information_schema.views where table_schema = current_schema() and table_name = ? limit 1',
                    [self::VIEW],
                ) !== null;
            }

            return Schema::hasTable(self::VIEW);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  Collection<int, ContactCompany>  $companies
     */
    public static function hydrate(Collection $companies): void
    {
        if ($companies->isEmpty()) {
            return;
        }

        if (! self::viewAvailable()) {
            $companies->each(function (ContactCompany $company): void {
                $company->setAttribute('created_on', $company->created_at?->format('m/d/Y'));
                $company->setAttribute('updated_on', $company->updated_at?->format('m/d/Y'));
                $company->setAttribute('nda_signed_on', $company->nda_signed_at?->format('m/d/Y'));
                $company->setAttribute('nda_expires_on', $company->nda_expires_at?->format('m/d/Y'));
                $company->setAttribute('employees', DirectoryClientCompany::listedEmployees($company));
            });

            return;
        }

        $rows = DB::table(self::VIEW)
            ->whereIn('id', $companies->pluck('id')->all())
            ->get()
            ->keyBy('id');

        $companies->each(function (ContactCompany $company) use ($rows): void {
            $row = $rows->get($company->id);

            if (! $row) {
                $company->setAttribute('employees', DirectoryClientCompany::listedEmployees($company));

                return;
            }

            $company->setAttribute('created_on', $row->created_on);
            $company->setAttribute('updated_on', $row->updated_on);
            $company->setAttribute('nda_signed_on', $row->nda_signed_on);
            $company->setAttribute('nda_expires_on', $row->nda_expires_on);
            $company->setAttribute('contacts_count', (int) $row->contacts_count);
            $company->setAttribute('contacts', self::decodeList($row->contacts));
            $company->setAttribute('phone_numbers', self::decodeList($row->phone_numbers));
            $company->setAttribute('email_addresses', self::decodeList($row->email_addresses));
            $company->setAttribute('addresses', self::decodeList($row->addresses));
            $company->setAttribute('primary_phone', self::decodeObject($row->primary_phone));
            $company->setAttribute('primary_email', self::decodeObject($row->primary_email));
            $company->setAttribute('headquarters', self::decodeObject($row->headquarters));
            $company->setAttribute('employees', self::listedEmployeesFromJson($row->employees, $company));
        });
    }

    /**
     * @return list<array{name: string, email: string, level_name: string|null, skills: list<string>, hire_date: string|null, date_of_birth: string|null, created_on: string|null}>
     */
    public static function listedEmployees(ContactCompany $company): array
    {
        if (! UserScopeGuard::contactCompanyIsClient($company)) {
            return [];
        }

        if (! self::viewAvailable()) {
            return DirectoryClientCompany::listedEmployees($company);
        }

        $row = DB::table(self::VIEW)->where('id', $company->id)->first();

        if (! $row) {
            return DirectoryClientCompany::listedEmployees($company);
        }

        return self::listedEmployeesFromJson($row->employees, $company);
    }

    /**
     * @return list<array{name: string, email: string, level_name: string|null, skills: list<string>, hire_date: string|null, date_of_birth: string|null, created_on: string|null}>
     */
    private static function listedEmployeesFromJson(mixed $employees, ContactCompany $company): array
    {
        if (! UserScopeGuard::contactCompanyIsClient($company)) {
            return [];
        }

        return collect(self::decodeList($employees))
            ->map(function (array $employee): array {
                $skills = collect($employee['skills'] ?? [])
                    ->map(function (mixed $skill): ?string {
                        if (is_array($skill)) {
                            $name = trim((string) ($skill['name'] ?? ''));

                            return $name !== '' ? $name : null;
                        }

                        $name = trim((string) $skill);

                        return $name !== '' ? $name : null;
                    })
                    ->filter()
                    ->values()
                    ->all();

                return [
                    'name' => (string) ($employee['name'] ?? ''),
                    'email' => (string) ($employee['email'] ?? ''),
                    'level_name' => $employee['level_name'] ?? null,
                    'skills' => $skills,
                    'hire_date' => $employee['hire_date'] ?? null,
                    'date_of_birth' => $employee['date_of_birth'] ?? null,
                    'created_on' => $employee['created_on'] ?? null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function decodeList(mixed $value): array
    {
        $decoded = self::decode($value);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodeObject(mixed $value): ?array
    {
        $decoded = self::decode($value);

        return is_array($decoded) ? $decoded : null;
    }

    private static function decode(mixed $value): mixed
    {
        if (is_array($value) || $value === null) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return json_decode($value, true);
    }
}
