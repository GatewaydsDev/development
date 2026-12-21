<?php

namespace App\Http\Controllers\ContactDirectory;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactDirectory\StoreContactCompanyRequest;
use App\Http\Requests\ContactDirectory\UpdateContactCompanyRequest;
use App\Models\ContactDirectory\AddressType;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\Employee;
use App\Models\User;
use App\Services\ContactDirectory\CompanyAddresses;
use App\Services\ContactDirectory\CompanyContactMethods;
use App\Support\DirectoryClientCompany;
use App\Support\NdaAccess;
use App\Support\UserDefaults;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContactCompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'is_active']);

        $companies = ContactCompany::query()
            ->tap(fn ($query) => NdaAccess::constrainContactCompanies($query, $request->user()))
            ->with(['primaryPhone', 'primaryEmail', 'headquarters'])
            ->withCount('contacts')
            ->when((string) ($filters['search'] ?? '') !== '', function ($query) use ($filters): void {
                $search = (string) $filters['search'];
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('website', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhereHas('addresses', fn ($query) => $query->where('city', 'like', "%{$search}%")->orWhere('state', 'like', "%{$search}%"))
                        ->orWhereHas('phoneNumbers', fn ($query) => $query->where('phone_number', 'like', "%{$search}%"))
                        ->orWhereHas('emailAddresses', fn ($query) => $query->where('email_address', 'like', "%{$search}%"));
                });
            })
            ->when(isset($filters['is_active']) && $filters['is_active'] !== '', fn ($query): Builder => $query->where('is_active', (bool) $filters['is_active']))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $companies->setCollection(
            $companies->getCollection()->map(function (ContactCompany $company): ContactCompany {
                $company->setAttribute('employees', DirectoryClientCompany::listedEmployees($company));

                return $company;
            }),
        );

        return Inertia::render('ContactDirectory/Companies/Index', [
            'filters' => $filters,
            'companies' => $companies,
        ]);
    }

    private function addressTypes()
    {
        return AddressType::orderBy('name')->get(['id', 'name']);
    }

    public function create(): Response
    {
        return Inertia::render('ContactDirectory/Companies/Form', [
            'company' => null,
            'addressTypes' => $this->addressTypes(),
            'ndaUsers' => NdaAccess::staff(),
            'clientLevels' => DirectoryClientCompany::clientLevels(),
            'portalUsers' => [],
            'companyEmployees' => [],
            'selectableEmployees' => DirectoryClientCompany::selectableEmployees(),
            'userDefaults' => [
                'password' => UserDefaults::password(),
            ],
            'clientPermissions' => DirectoryClientCompany::clientPermissionChoices(),
            'canManageClientUsers' => (bool) request()->user()?->canManageClientUsers(),
        ]);
    }

    public function emailAvailability(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('manage-contacts-directory'), 403);

        $validated = $request->validate([
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'user' => ['nullable', 'uuid', Rule::exists(User::class, 'uuid')],
            'employee' => ['nullable', 'uuid', Rule::exists(Employee::class, 'uuid')],
        ]);

        $email = strtolower(trim((string) ($validated['email'] ?? '')));

        if ($email === '') {
            return response()->json(['available' => true]);
        }

        $ignoreUserId = null;

        if (! empty($validated['user'])) {
            $ignoreUserId = User::query()->where('uuid', $validated['user'])->value('id');
        }

        if (! $ignoreUserId && ! empty($validated['employee'])) {
            $ignoreUserId = Employee::query()->where('uuid', $validated['employee'])->value('user_id');
        }

        $exists = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->when($ignoreUserId, fn ($query, int $userId) => $query->whereKeyNot($userId))
            ->exists();

        return response()->json([
            'available' => ! $exists,
        ]);
    }

    public function edit(ContactCompany $company): Response
    {
        return Inertia::render('ContactDirectory/Companies/Form', [
            'company' => $company->load(['phoneNumbers', 'emailAddresses', 'addresses', 'ndaUsers:id,name']),
            'addressTypes' => $this->addressTypes(),
            'ndaUsers' => NdaAccess::staff(),
            'clientLevels' => DirectoryClientCompany::clientLevels(),
            'portalUsers' => DirectoryClientCompany::portalUsers($company),
            'companyEmployees' => DirectoryClientCompany::companyEmployees($company),
            'selectableEmployees' => DirectoryClientCompany::selectableEmployees($company),
            'userDefaults' => [
                'password' => UserDefaults::password(),
            ],
            'clientPermissions' => DirectoryClientCompany::clientPermissionChoices(),
            'canManageClientUsers' => (bool) request()->user()?->canManageClientUsers(),
        ]);
    }

    public function show(Request $request, ContactCompany $company): Response
    {
        abort_unless(NdaAccess::allows($request->user(), $company), 403);
        NdaAccess::logView($request->user(), $request, $company);
        $company->load(['phoneNumbers', 'emailAddresses', 'addresses.type'])->loadCount('contacts');

        $contacts = $company->contacts()
            ->withPrimaryDetails()
            ->orderBy('last_name')
            ->paginate(20, ['*'], 'contacts_page')
            ->withQueryString();

        return Inertia::render('ContactDirectory/Companies/Show', [
            'company' => $company,
            'projects' => $company->projects()->get(['projects.uuid', 'projects.name', 'projects.project_number'])->map->only(['uuid', 'name', 'project_number'])->values(),
            'contacts' => $contacts,
        ]);
    }

    public function store(StoreContactCompanyRequest $request, CompanyContactMethods $methods, CompanyAddresses $addresses): mixed
    {
        $data = $request->validated();
        $company = DB::transaction(function () use ($request, $data, $methods, $addresses) {
            $company = ContactCompany::create(collect($data)->except(['phone_numbers', 'email_addresses', 'addresses', 'nda_user_ids', 'portal_users'])->all());
            $methods->sync($company, $data);
            $addresses->sync($company, $data);
            NdaAccess::sync($company, is_array($data['nda_user_ids'] ?? null) ? $data['nda_user_ids'] : []);
            DirectoryClientCompany::sync($company);
            if (array_key_exists('portal_users', $data)) {
                DirectoryClientCompany::syncUsers($company, is_array($data['portal_users']) ? $data['portal_users'] : [], $request->user());
            }
            if (! $company->fresh()?->is_client) {
                DirectoryClientCompany::clearCompanyEmployees($company);
            }

            return $company;
        });

        return redirect()->route('contact-directory.companies.show', $company)->with('success', 'Company created successfully.');
    }

    public function update(UpdateContactCompanyRequest $request, ContactCompany $company, CompanyContactMethods $methods, CompanyAddresses $addresses): mixed
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $company, $data, $methods, $addresses): void {
            $company = ContactCompany::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $company->update(collect($data)->except(['phone_numbers', 'email_addresses', 'addresses', 'nda_user_ids', 'portal_users'])->all());
            $methods->sync($company, $data);
            $addresses->sync($company, $data);
            if (array_key_exists('nda_user_ids', $data)) {
                NdaAccess::sync($company, is_array($data['nda_user_ids']) ? $data['nda_user_ids'] : []);
            }
            DirectoryClientCompany::sync($company->fresh());
            if (array_key_exists('portal_users', $data)) {
                DirectoryClientCompany::syncUsers($company->fresh(), is_array($data['portal_users']) ? $data['portal_users'] : [], $request->user());
            }
            if (! $company->fresh()?->is_client) {
                DirectoryClientCompany::clearCompanyEmployees($company->fresh());
            }
        });

        return redirect()->route('contact-directory.companies.show', $company)->with('success', 'Company updated successfully.');
    }
}
