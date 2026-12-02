<?php

namespace App\Support;

use App\Models\Bid;
use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\Product;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SupplierQuotation;
use App\Models\Takeoff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class QuickSearch
{
    /**
     * @var array<string, string>
     */
    public const TYPES = [
        'suppliers' => 'Suppliers',
        'contacts' => 'Contacts',
        'projects' => 'Projects',
        'takeoffs' => 'Takeoffs',
        'quotations' => 'Quotes',
        'supplier_quotations' => 'Supplier quotes',
        'products' => 'Products',
        'bids' => 'Bids',
    ];

    /**
     * @return list<string>
     */
    public static function allowed(User $user): array
    {
        $types = [];

        if (Gate::forUser($user)->allows('view-contacts-directory')) {
            $types[] = 'suppliers';
            $types[] = 'contacts';
        }

        if (ProjectAccess::canView($user)) {
            $types[] = 'projects';
        }

        if (TakeoffAccess::canView($user)) {
            $types[] = 'takeoffs';
        }

        if (QuotationAccess::canView($user)) {
            $types[] = 'quotations';
        }

        if (TakeoffAccess::canViewPricing($user)) {
            $types[] = 'supplier_quotations';
        }

        if (ProductAccess::canView($user)) {
            $types[] = 'products';
        }

        if (BidAccess::canView($user)) {
            $types[] = 'bids';
        }

        return $types;
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    public static function search(User $user, string $type, string $query): array
    {
        abort_unless(in_array($type, self::allowed($user), true), 403);

        $term = trim($query);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        if (self::viewReady()) {
            return self::fromView($type, $like);
        }

        return match ($type) {
            'suppliers' => self::contacts($like, true),
            'contacts' => self::contacts($like, false),
            'projects' => self::projects($like),
            'takeoffs' => self::takeoffs($like),
            'quotations' => self::quotations($like),
            'supplier_quotations' => self::supplierQuotations($like),
            'products' => self::products($like),
            'bids' => self::bids($like),
            default => [],
        };
    }

    private static function viewReady(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= Schema::hasTable('quick_search');
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function fromView(string $type, string $like): array
    {
        return DB::table('quick_search')
            ->where('kind', $type === 'suppliers' ? 'contacts' : $type)
            ->when($type === 'suppliers', fn ($query) => $query->where('contact_type', 'supplier'))
            ->where('search_text', 'like', $like)
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get(['uuid', 'title', 'detail'])
            ->map(fn (object $row): array => self::row(
                (string) $row->title,
                (string) ($row->detail ?? ''),
                self::href($type, (string) $row->uuid),
            ))
            ->all();
    }

    private static function href(string $type, string $uuid): string
    {
        return match ($type) {
            'suppliers', 'contacts' => route('contact-directory.contacts.show', $uuid),
            'projects' => route('admin.projects.show', $uuid),
            'takeoffs' => route('admin.takeoffs.show', $uuid),
            'quotations' => route('admin.quotations.show', $uuid),
            'supplier_quotations' => route('admin.supplier-quotations.edit', $uuid),
            'products' => route('admin.products.show', $uuid),
            'bids' => route('admin.bids.show', $uuid),
            default => route('dashboard'),
        };
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function contacts(string $like, bool $suppliersOnly): array
    {
        return ContactDirectoryContact::query()
            ->with(['company:id,name', 'primaryPhone', 'primaryEmail'])
            ->when($suppliersOnly, fn ($query) => $query->where('contact_type', 'supplier'))
            ->where(function ($query) use ($like): void {
                $query->where('supplier_name', 'like', $like)
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('website', 'like', $like)
                    ->orWhere('job_title', 'like', $like)
                    ->orWhereHas('company', fn ($company) => $company->where('name', 'like', $like))
                    ->orWhereHas('phoneNumbers', fn ($phone) => $phone->where('phone_number', 'like', $like))
                    ->orWhereHas('emailAddresses', fn ($email) => $email->where('email_address', 'like', $like))
                    ->orWhereHas('offerings', fn ($offering) => $offering->where('name', 'like', $like));
            })
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(function (ContactDirectoryContact $contact): array {
                $person = $contact->fullName();
                $title = $contact->contact_type === 'supplier' ? $contact->supplierLabel() : ($person !== '' ? $person : $contact->supplierLabel());

                return self::row($title, self::join([
                    $contact->contact_type === 'supplier' && $person !== '' && $person !== $title ? $person : null,
                    $contact->primaryPhone?->phone_number,
                    $contact->primaryEmail?->email_address,
                    $contact->company?->name,
                ]), route('contact-directory.contacts.show', $contact));
            })
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function projects(string $like): array
    {
        return Project::query()
            ->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('project_number', 'like', $like))
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(fn (Project $project): array => self::row(
                $project->name,
                self::join([$project->project_number]),
                route('admin.projects.show', $project),
            ))
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function takeoffs(string $like): array
    {
        return Takeoff::query()
            ->with('project:id,name,project_number')
            ->where(function ($query) use ($like): void {
                $query->where('title', 'like', $like)
                    ->orWhereHas('project', fn ($project) => $project->where('name', 'like', $like)->orWhere('project_number', 'like', $like));
            })
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(fn (Takeoff $takeoff): array => self::row(
                $takeoff->title,
                self::join([
                    $takeoff->project?->project_number,
                    $takeoff->project?->name,
                    $takeoff->status ? ucfirst(str_replace('_', ' ', $takeoff->status)) : null,
                ]),
                route('admin.takeoffs.show', $takeoff),
            ))
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function quotations(string $like): array
    {
        return Quotation::query()
            ->with('project:id,name,project_number')
            ->where(function ($query) use ($like): void {
                $query->where('quotation_number', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhereHas('project', fn ($project) => $project->where('name', 'like', $like)->orWhere('project_number', 'like', $like));
            })
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(fn (Quotation $quotation): array => self::row(
                $quotation->quotation_number ?: ($quotation->title ?: 'Quote'),
                self::join([$quotation->title, $quotation->project?->name, $quotation->status ? ucfirst($quotation->status) : null]),
                route('admin.quotations.show', $quotation),
            ))
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function supplierQuotations(string $like): array
    {
        return SupplierQuotation::query()
            ->with('takeoff:id,title')
            ->where(function ($query) use ($like): void {
                $query->where('supplier_name', 'like', $like)
                    ->orWhere('quote_number', 'like', $like)
                    ->orWhereHas('takeoff', fn ($takeoff) => $takeoff->where('title', 'like', $like));
            })
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(fn (SupplierQuotation $quote): array => self::row(
                $quote->quote_number ?: ($quote->supplier_name ?: 'Supplier quote'),
                self::join([$quote->supplier_name, $quote->takeoff?->title]),
                route('admin.supplier-quotations.edit', $quote),
            ))
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function products(string $like): array
    {
        return Product::query()
            ->with(['manufacturer:id,name', 'productKind:id,name'])
            ->where(function ($query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('abbreviation', 'like', $like)
                    ->orWhereHas('manufacturer', fn ($manufacturer) => $manufacturer->where('name', 'like', $like));
            })
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(fn (Product $product): array => self::row(
                $product->name,
                self::join([$product->sku, $product->manufacturer?->name, $product->kind ? ucfirst($product->kind) : null]),
                route('admin.products.show', $product),
            ))
            ->all();
    }

    /**
     * @return list<array{title: string, detail: string, href: string}>
     */
    private static function bids(string $like): array
    {
        return Bid::query()
            ->with('project:id,name,project_number')
            ->whereHas('project', fn ($project) => $project->where('name', 'like', $like)->orWhere('project_number', 'like', $like))
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(fn (Bid $bid): array => self::row(
                $bid->project?->name ?: 'Bid',
                self::join([$bid->project?->project_number, 'Bid']),
                route('admin.bids.show', $bid),
            ))
            ->all();
    }

    /**
     * @param  list<string|null>  $parts
     */
    private static function join(array $parts): string
    {
        return implode(' · ', array_values(array_filter($parts, fn (?string $part): bool => filled($part))));
    }

    /**
     * @return array{title: string, detail: string, href: string}
     */
    private static function row(string $title, string $detail, string $href): array
    {
        return [
            'title' => $title !== '' ? $title : 'Record',
            'detail' => $detail,
            'href' => $href,
        ];
    }
}
