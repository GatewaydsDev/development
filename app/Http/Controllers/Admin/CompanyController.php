<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\NdaAccess;
use App\Support\PostalCode;
use App\Support\StateInitials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function show(Request $request): Response
    {
        $company = Company::query()
            ->latest()
            ->first();

        if ($company instanceof Company && ! NdaAccess::allows($request->user(), $company)) {
            abort(403);
        }

        if ($company instanceof Company) {
            NdaAccess::logView($request->user(), $request, $company);
        }

        return Inertia::render('Admin/Company/Show', [
            'ndaUsers' => NdaAccess::staff(),
            'company' => $company
                ? [
                    'id' => $company->id,
                    'uuid' => $company->uuid,
                    'name' => $company->name,
                    'company_type' => $company->company_type ?: 'parent',
                    'is_client' => (bool) $company->is_client,
                    'client_portal_enabled' => (bool) $company->client_portal_enabled,
                    'speciality' => $company->speciality,
                    'legal_name' => $company->legal_name,
                    'logo_url' => $company->logo_path
                        ? asset('storage/'.$company->logo_path)
                        : null,
                    'email' => $company->email,
                    'phone_number' => $company->phone_number,
                    'contact_phone_number' => $company->contact_phone_number,
                    'address_line_1' => $company->address_line_1,
                    'address_line_2' => $company->address_line_2,
                    'city' => $company->city,
                    'state' => $company->state,
                    'postal_code' => $company->postal_code,
                    'country' => $company->country,
                    'website_url' => $company->website_url,
                    'contact_url' => $company->contact_url,
                    'notes' => $company->notes,
                    'is_active' => $company->is_active,
                    'is_nda' => (bool) $company->is_nda,
                    'nda_signed_at' => $company->nda_signed_at?->toDateString(),
                    'nda_expires_at' => $company->nda_expires_at?->toDateString(),
                    'nda_notes' => $company->nda_notes,
                    'nda_user_ids' => $company->ndaUsers()->pluck('users.id')->map(fn (mixed $id): int => (int) $id)->all(),
                ]
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if(Company::query()->exists(), 403);

        $validated = $this->validatedCompanyData($request);
        $userIds = $validated['nda_user_ids'] ?? [];
        unset($validated['nda_user_ids']);
        $validated['company_type'] = Company::TYPE_PARENT;
        $company = Company::create($this->companyDataWithLogo($request, null, $validated));

        if ($request->exists('nda_user_ids')) {
            NdaAccess::sync($company, is_array($userIds) ? $userIds : []);
        }

        return redirect()
            ->route('admin.company.show')
            ->with('success', 'Company data saved successfully.');
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $validated = $this->validatedCompanyData($request);
        $userIds = $validated['nda_user_ids'] ?? [];
        unset($validated['nda_user_ids']);
        $validated['company_type'] = Company::TYPE_PARENT;
        $company->update($this->companyDataWithLogo($request, $company, $validated));

        if ($request->exists('nda_user_ids')) {
            NdaAccess::sync($company, is_array($userIds) ? $userIds : []);
        }

        return redirect()
            ->route('admin.company.show')
            ->with('success', 'Company data updated successfully.');
    }

    public function destroy(Company $company): RedirectResponse
    {
        if ($company->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
        }

        $company->delete();

        return redirect()
            ->route('admin.company.show')
            ->with('success', 'Company profile deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedCompanyData(Request $request): array
    {
        StateInitials::prepare($request, 'state');
        PostalCode::prepare($request, 'postal_code');
        $this->prepareWebsite($request);
        NdaAccess::prepare($request);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'speciality' => ['nullable', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:50'],
            'contact_phone_number' => ['nullable', 'string', 'max:50'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => StateInitials::optionalRules(),
            'postal_code' => PostalCode::optionalRules(),
            'country' => ['nullable', 'string', 'max:255'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'contact_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
            'remove_logo' => ['boolean'],
            ...NdaAccess::rules(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function companyDataWithLogo(Request $request, ?Company $company, array $validated): array
    {
        unset($validated['logo'], $validated['remove_logo']);

        if ($request->boolean('remove_logo') && $company?->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
            $validated['logo_path'] = null;
        }

        if ($request->hasFile('logo')) {
            if ($company?->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }

            $validated['logo_path'] = $request->file('logo')->store('company-logos', 'public');
        }

        return $validated;
    }

    private function prepareWebsite(Request $request): void
    {
        $website = trim((string) $request->input('website_url', ''));

        if ($website === '' || preg_match('#^https?://$#i', $website) === 1) {
            $request->merge(['website_url' => null]);

            return;
        }

        if (preg_match('#^https?://#i', $website) !== 1) {
            $request->merge(['website_url' => 'https://'.$website]);
        }
    }
}
