<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DoorConfiguration;
use App\Models\DoorConstruction;
use App\Models\DoorFinish;
use App\Models\DoorHinge;
use App\Models\DoorSoundSeal;
use App\Models\DoorThreshold;
use App\Models\DoorVisionLight;
use App\Models\DoorFrame;
use App\Models\DoorPanel;
use App\Models\DoorHanding;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ProductCatalogImage;
use App\Models\ProductCategory;
use App\Models\ProductFireLabel;
use App\Models\ProductKind;
use App\Models\ProductCamLiftHinge;
use App\Models\ProductSciStandard;
use App\Models\ProductClassType;
use App\Models\ProductStcRating;
use App\Models\ProductThickness;
use App\Models\ProductWeight;
use App\Models\ProductOperation;
use App\Models\ProductSubcategory;
use App\Models\ProductModel;
use App\Models\ProductStatePrice;
use App\Models\ProductType;
use App\Models\TaxState;
use App\Models\User;
use App\Models\WindowGlassType;
use App\Models\WindowGlazingType;
use App\Models\WindowSeal;
use App\Support\CatalogThumbnail;
use App\Support\ProductAccess;
use App\Support\ProductActivity;
use App\Support\ProductCatalogOptions;
use App\Support\ProductViews;
use App\Support\ProductCatalogDocument;
use App\Support\ProductSpec;
use App\Support\StateInitials;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    private const PRODUCT_PAGE_SIZES = [5, 10, 25, 50];

    public function index(Request $request): Response
    {
        abort_unless(ProductAccess::canView($request->user()), 403);

        $search = (string) $request->query('search', '');
        $typeId = (int) $request->query('type', 0);
        $categoryId = (int) $request->query('category', 0);
        $subcategoryId = (int) $request->query('subcategory', 0);
        $highlight = (string) $request->query('highlight', '');
        $perPage = $this->productsPerPage($request);
        $specFilters = $this->doorSpecFilters($request);

        $productsQuery = $this->productListingQuery($request)->orderBy('products.id');
        $page = $request->filled('page') ? (int) $request->query('page') : null;

        if ($page === null && $highlight !== '') {
            $highlightedId = (clone $productsQuery)->where('products.uuid', $highlight)->value('products.id');

            if ($highlightedId) {
                $before = (clone $productsQuery)->where('products.id', '<', $highlightedId)->count();
                $page = intdiv($before, $perPage) + 1;
            }
        }

        $products = $productsQuery
            ->paginate($perPage, ['*'], 'page', $page)
            ->withQueryString();
        $doorOverview = ProductViews::forProducts(
            $products->getCollection()->pluck('id')->map(fn ($id): int => (int) $id)->all(),
        );
        $products->getCollection()->each(function (Product $product) use ($doorOverview): void {
            if (isset($doorOverview[$product->id])) {
                ProductViews::hydrate($product, $doorOverview[$product->id]);
            }
        });
        $this->attachWindowSpecs($products->getCollection());

        return Inertia::render('Admin/Products/Index', [
            'filters' => [
                'search' => $search,
                'type' => $typeId > 0 ? $typeId : '',
                'category' => $categoryId > 0 ? $categoryId : '',
                'subcategory' => $subcategoryId > 0 ? $subcategoryId : '',
                'specs' => $specFilters,
                'highlight' => $highlight !== '' ? $highlight : null,
                'per_page' => $perPage,
            ],
            'options' => $this->options($request->user()),
            'products' => $products->through(
                fn (Product $product): array => $this->productPayload(
                    $product,
                    summary: true,
                    doorOverview: $doorOverview[$product->id] ?? null,
                ),
            ),
        ]);
    }

    private function productsPerPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 5);

        return in_array($perPage, self::PRODUCT_PAGE_SIZES, true) ? $perPage : 5;
    }

    public function print(Request $request): HttpResponse
    {
        abort_unless(ProductAccess::canView($request->user()), 403);

        return $this->catalogDocument($request)->printResponse('admin.products.catalog');
    }

    public function exportPdf(Request $request): HttpResponse
    {
        abort_unless(ProductAccess::canView($request->user()), 403);

        return $this->catalogDocument($request)->pdfResponse();
    }

    public function exportWord(Request $request): BinaryFileResponse
    {
        abort_unless(ProductAccess::canView($request->user()), 403);

        return $this->catalogDocument($request)->wordResponse();
    }

    public function create(Request $request): Response
    {
        abort_unless(ProductAccess::canCreate($request->user()), 403);

        return Inertia::render('Admin/Products/Create', [
            'options' => $this->options($request->user()),
        ]);
    }

    public function modelAvailability(Request $request): JsonResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'manufacturer_id' => ['nullable', 'integer', Rule::exists(Manufacturer::class, 'id')],
            'product_category_id' => ['nullable', 'integer', Rule::exists(ProductCategory::class, 'id')],
            'product_subcategory_id' => ['nullable', 'integer', Rule::exists(ProductSubcategory::class, 'id')],
            'product_id' => ['nullable', 'integer', Rule::exists(Product::class, 'id')],
        ]);

        $name = trim((string) ($validated['name'] ?? ''));
        $manufacturerId = isset($validated['manufacturer_id'])
            ? (int) $validated['manufacturer_id']
            : null;
        $categoryId = isset($validated['product_category_id'])
            ? (int) $validated['product_category_id']
            : null;
        $subcategoryId = isset($validated['product_subcategory_id'])
            ? (int) $validated['product_subcategory_id']
            : null;

        if ($name === '' || ! $manufacturerId || ! $categoryId || ! $subcategoryId) {
            return response()->json(['available' => true]);
        }

        $product = isset($validated['product_id'])
            ? Product::query()->find($validated['product_id'])
            : null;

        return response()->json([
            'available' => ! $this->modelNameTaken(
                $name,
                $manufacturerId,
                $this->categoryIdFor([
                    'product_category_id' => $categoryId,
                    'product_subcategory_id' => $subcategoryId,
                ], $product),
                $subcategoryId,
                $product,
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ProductAccess::canCreate($request->user()), 403);

        $validated = $this->validatedProduct($request);

        $product = DB::transaction(function () use ($request, $validated): Product {
            $product = Product::create($this->productAttributes($request, $validated));
            $this->syncRelatedCatalogs($product, $validated);
            ProductActivity::record($product, $request->user(), ProductOperation::CREATED);

            return $product;
        });

        return redirect()
            ->route('admin.products.index', ['highlight' => $product->uuid])
            ->with('success', 'Product created successfully.');
    }

    public function storeCatalog(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['nullable', 'string', Rule::in(Product::KINDS)],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $name = trim($validated['name']);
        $existing = Product::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Product already exists.');
        }

        $product = Product::create([
            'name' => $name,
            'kind' => $validated['kind'] ?? Product::KIND_PART,
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
        ]);
        ProductActivity::record($product, $request->user(), ProductOperation::CREATED);

        return back()->with('success', 'Product added successfully.');
    }

    public function storeManufacturer(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = Manufacturer::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Manufacturer already exists.');
        }

        Manufacturer::create(['name' => $name]);

        return back()->with('success', 'Manufacturer added successfully.');
    }

    public function storeCatalogImage(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'product_category_id' => ['required', 'integer', 'exists:product_categories,id'],
            'product_subcategory_id' => [
                'required',
                'integer',
                Rule::exists('product_subcategories', 'id')->where(
                    'product_category_id',
                    (int) $request->input('product_category_id'),
                ),
            ],
            'manufacturer_id' => ['required', 'integer', 'exists:manufacturers,id'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
        ]);

        $stored = CatalogThumbnail::store($request->file('image'));
        $existing = ProductCatalogImage::query()
            ->where('product_category_id', $validated['product_category_id'])
            ->where('product_subcategory_id', $validated['product_subcategory_id'])
            ->where('manufacturer_id', $validated['manufacturer_id'])
            ->first();

        foreach (array_filter([$existing?->path, $existing?->preview_path]) as $oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        ProductCatalogImage::query()->updateOrCreate(
            [
                'product_category_id' => $validated['product_category_id'],
                'product_subcategory_id' => $validated['product_subcategory_id'],
                'manufacturer_id' => $validated['manufacturer_id'],
            ],
            $stored,
        );

        return back()->with('success', 'Image added.');
    }

    public function storeModel(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = ProductModel::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Model already exists.');
        }

        ProductModel::create(['name' => $name]);

        return back()->with('success', 'Model added successfully.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $canonical = collect(ProductType::canonicalNames())
            ->first(fn (string $canonicalName): bool => strcasecmp($canonicalName, $name) === 0);
        $storedName = $canonical ?? $name;

        $existing = ProductType::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($storedName)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Type already exists.');
        }

        ProductType::create([
            'name' => $storedName,
            'allows_parts' => ProductType::allowsPartsFromName($storedName),
            'sort_order' => ProductType::sortOrderForName($storedName),
        ]);

        return back()->with('success', 'Type added successfully.');
    }

    public function storeConstruction(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorConstruction::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Construction already exists.');
        }

        DoorConstruction::create(['name' => $name]);

        return back()->with('success', 'Construction added successfully.');
    }

    public function storeConfiguration(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorConfiguration::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Configuration already exists.');
        }

        DoorConfiguration::create(['name' => $name]);

        return back()->with('success', 'Configuration added successfully.');
    }

    public function storeFrame(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorFrame::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Frame already exists.');
        }

        DoorFrame::create(['name' => $name]);

        return back()->with('success', 'Frame added successfully.');
    }

    public function storePanel(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorPanel::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Door panel already exists.');
        }

        DoorPanel::create(['name' => $name]);

        return back()->with('success', 'Door panel added successfully.');
    }

    public function storeFinish(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorFinish::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Finish already exists.');
        }

        DoorFinish::create(['name' => $name]);

        return back()->with('success', 'Finish added successfully.');
    }

    public function storeHinge(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorHinge::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Hinge already exists.');
        }

        DoorHinge::create(['name' => $name]);

        return back()->with('success', 'Hinge added successfully.');
    }

    public function storeSoundSeal(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorSoundSeal::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Sound seal already exists.');
        }

        DoorSoundSeal::create(['name' => $name]);

        return back()->with('success', 'Sound seal added successfully.');
    }

    public function storeVisionLight(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorVisionLight::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Vision light already exists.');
        }

        DoorVisionLight::create(['name' => $name]);

        return back()->with('success', 'Vision light added successfully.');
    }

    public function storeThreshold(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorThreshold::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Threshold already exists.');
        }

        DoorThreshold::create(['name' => $name]);

        return back()->with('success', 'Threshold added successfully.');
    }

    public function storeHanding(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = DoorHanding::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Handing already exists.');
        }

        DoorHanding::create(['name' => $name]);

        return back()->with('success', 'Handing added successfully.');
    }

    public function storeWindowStc(Request $request): RedirectResponse
    {
        $name = ProductSpec::stc($request->input('name'));

        if ($name === null) {
            throw ValidationException::withMessages([
                'name' => 'Enter an STC rating, such as 46.',
            ]);
        }

        $request->merge(['name' => $name]);

        return $this->storeReusableCatalog($request, ProductStcRating::class, 'STC');
    }

    public function storeWindowThickness(Request $request): RedirectResponse
    {
        $name = ProductSpec::thickness($request->input('name'));

        if ($name === null) {
            throw ValidationException::withMessages([
                'name' => 'Enter a thickness.',
            ]);
        }

        $request->merge(['name' => $name]);

        return $this->storeReusableCatalog($request, ProductThickness::class, 'Thickness');
    }

    public function storeWindowWeight(Request $request): RedirectResponse
    {
        return $this->storeReusableCatalog($request, ProductWeight::class, 'Weight');
    }

    public function storeWindowClassType(Request $request): RedirectResponse
    {
        return $this->storeReusableCatalog($request, ProductClassType::class, 'Class type');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = ProductCategory::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Category already exists.');
        }

        $sortOrder = (int) ProductCategory::query()->max('sort_order');

        ProductCategory::create([
            'name' => $name,
            'sort_order' => $sortOrder + 1,
        ]);

        return back()->with('success', 'Category added successfully.');
    }

    public function storeSubcategory(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'product_category_id' => [
                'required',
                'integer',
                Rule::exists(ProductCategory::class, 'id'),
            ],
        ]);

        $name = trim($validated['name']);
        $categoryId = (int) $validated['product_category_id'];
        $existing = ProductSubcategory::query()
            ->where('product_category_id', $categoryId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Subcategory already exists.');
        }

        $sortOrder = (int) ProductSubcategory::query()
            ->where('product_category_id', $categoryId)
            ->max('sort_order');

        ProductSubcategory::create([
            'product_category_id' => $categoryId,
            'name' => $name,
            'kind' => preg_match('/\bwindows?\b/i', $name) === 1 ? 'window' : 'door',
            'sort_order' => $sortOrder + 1,
        ]);

        return back()->with('success', 'Subcategory added successfully.');
    }

    public function storeGlassType(Request $request): RedirectResponse
    {
        return $this->storeReusableCatalog($request, WindowGlassType::class, 'Glass type');
    }

    public function storeGlazingType(Request $request): RedirectResponse
    {
        return $this->storeReusableCatalog($request, WindowGlazingType::class, 'Glazing type');
    }

    public function storeSeal(Request $request): RedirectResponse
    {
        return $this->storeReusableCatalog($request, WindowSeal::class, 'Seal');
    }

    public function storeTaxState(Request $request): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        StateInitials::prepare($request, 'name');

        $validated = $request->validate([
            'name' => StateInitials::requiredRules(),
            'rate' => ['nullable', 'numeric', 'min:0', 'max:999.999'],
        ]);

        $name = $validated['name'];
        $existing = TaxState::findForProjectState($name);

        if ($existing) {
            if (array_key_exists('rate', $validated) && $validated['rate'] !== null) {
                $existing->update(['rate' => $validated['rate']]);
            }

            return back()->with('success', 'State tax already exists.');
        }

        TaxState::create([
            'name' => $name,
            'rate' => $validated['rate'] ?? null,
        ]);

        return back()->with('success', 'State tax added successfully.');
    }

    public function show(Request $request, Product $product): Response
    {
        abort_unless(ProductAccess::canView($request->user()), 403);

        $overview = ProductViews::find($product->id);
        $this->loadProductPage($product, $overview);

        return Inertia::render('Admin/Products/Show', [
            'product' => $this->productPayload($product, doorOverview: $overview),
            'options' => $this->options($request->user()),
        ]);
    }

    public function edit(Request $request, Product $product): Response
    {
        abort_unless(ProductAccess::canUpdate($request->user()), 403);

        $overview = ProductViews::find($product->id);
        $this->loadProductPage($product, $overview);

        return Inertia::render('Admin/Products/Edit', [
            'product' => $this->productPayload($product, doorOverview: $overview),
            'options' => $this->options($request->user(), $product),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless(ProductAccess::canUpdate($request->user()), 403);

        $validated = $this->validatedProduct($request, $product);

        DB::transaction(function () use ($request, $product, $validated): void {
            $product->fill($this->productAttributes($request, $validated, $product))->save();
            $this->syncRelatedCatalogs($product, $validated);
            ProductActivity::record($product, $request->user(), ProductOperation::UPDATED);
        });

        return redirect()
            ->route('admin.products.index', ['highlight' => $product->uuid])
            ->with('success', 'Product updated successfully.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        abort_unless(ProductAccess::canDelete($request->user()), 403);

        DB::transaction(function () use ($request, $product): void {
            ProductActivity::record($product, $request->user(), ProductOperation::REMOVED);
            $product->delete();
        });

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Product removed successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedProduct(Request $request, ?Product $product = null): array
    {
        $rules = [
            'manufacturer_id' => [
                'required',
                'integer',
                Rule::exists(Manufacturer::class, 'id'),
            ],
            'product_model_id' => [
                'nullable',
                'integer',
                Rule::exists(ProductModel::class, 'id'),
                'required_without:name',
                function (string $attribute, mixed $value, \Closure $fail) use ($product, $request): void {
                    if (! filled($value)) {
                        return;
                    }

                    $model = ProductModel::query()->find($value);

                    if ($model && $this->productIdentityTaken($model->name, $request, $product)) {
                        $fail('This category, subcategory, and manufacturer already have this model.');
                    }
                },
            ],
            'name' => [
                'nullable',
                'string',
                'max:255',
                'required_without:product_model_id',
                function (string $attribute, mixed $value, \Closure $fail) use ($product, $request): void {
                    if (! filled($value)) {
                        return;
                    }

                    if ($this->productIdentityTaken((string) $value, $request, $product)) {
                        $fail('This category, subcategory, and manufacturer already have this model.');
                    }
                },
            ],
            'abbreviation' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique(Product::class, 'abbreviation')->ignore($product?->id),
            ],
            'sku' => ['nullable', 'string', 'max:100'],
            'product_type_id' => [
                'required',
                'integer',
                Rule::exists(ProductType::class, 'id'),
            ],
            'product_category_id' => [
                'nullable',
                'integer',
                Rule::exists(ProductCategory::class, 'id'),
            ],
            'product_subcategory_id' => [
                'nullable',
                'integer',
                Rule::exists(ProductSubcategory::class, 'id'),
            ],
            'description' => ['nullable', 'string', 'max:65000'],
            'notes' => ['nullable', 'string', 'max:65000'],
            'rf_shielding' => ['nullable', 'string', 'max:255'],
            'sci_standard' => ['nullable', 'string', 'max:255'],
            'cam_lift_hinge' => ['nullable', 'string', 'max:255'],
            'stc_rating' => ['nullable', 'string', 'max:255'],
            'ada' => ['nullable', 'boolean'],
            'fire_label' => ['nullable', 'string', 'max:255'],
            'thickness' => ['nullable', 'string', 'max:255'],
            'area_tested' => ['nullable', 'string', 'max:255'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'window_stc_ratings' => ['nullable', 'array'],
            'window_stc_ratings.*.stc_rating_id' => ['nullable', 'integer', Rule::exists(ProductStcRating::class, 'id')],
            'window_thicknesses' => ['nullable', 'array'],
            'window_thicknesses.*.thickness_id' => ['nullable', 'integer', Rule::exists(ProductThickness::class, 'id')],
            'window_weights' => ['nullable', 'array'],
            'window_weights.*.weight_id' => ['nullable', 'integer', Rule::exists(ProductWeight::class, 'id')],
            'window_class_types' => ['nullable', 'array'],
            'window_class_types.*.class_type_id' => ['nullable', 'integer', Rule::exists(ProductClassType::class, 'id')],
            'window_glasses' => ['nullable', 'array'],
            'window_glasses.*.glass_type_id' => ['nullable', 'integer', Rule::exists(WindowGlassType::class, 'id')],
            'window_glass_type_id' => [
                'nullable',
                'integer',
                Rule::exists(WindowGlassType::class, 'id'),
            ],
            'window_glazing_type_id' => [
                'nullable',
                'integer',
                Rule::exists(WindowGlazingType::class, 'id'),
            ],
            'window_seal_id' => [
                'nullable',
                'integer',
                Rule::exists(WindowSeal::class, 'id'),
            ],
            'state_prices' => ['array'],
            'state_prices.*.tax_state_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(TaxState::class, 'id'),
            ],
            'state_prices.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:999.999'],
            'state_prices.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'state_prices.*.markup_percent' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'state_prices.*.min_markup_percent' => [
                'nullable',
                'numeric',
                'min:0',
                'max:999.99',
            ],
            'configurations' => ['array'],
            'configurations.*.configuration_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorConfiguration::class, 'id'),
            ],
            'frames' => ['array'],
            'frames.*.frame_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorFrame::class, 'id'),
            ],
            'panels' => ['array'],
            'panels.*.panel_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorPanel::class, 'id'),
            ],
            'finishes' => ['array'],
            'finishes.*.finish_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorFinish::class, 'id'),
            ],
            'hinges' => ['array'],
            'hinges.*.hinge_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorHinge::class, 'id'),
            ],
            'sound_seals' => ['array'],
            'sound_seals.*.sound_seal_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorSoundSeal::class, 'id'),
            ],
            'vision_lights' => ['array'],
            'vision_lights.*.vision_light_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorVisionLight::class, 'id'),
            ],
            'thresholds' => ['array'],
            'thresholds.*.threshold_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorThreshold::class, 'id'),
            ],
            'handings' => ['array'],
            'handings.*.handing_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorHanding::class, 'id'),
            ],
            'constructions' => ['array'],
            'constructions.*.construction_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(DoorConstruction::class, 'id'),
            ],
            'parts' => ['array'],
            'parts.*.part_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(Product::class, 'id')->where('kind_id', ProductKind::idFor(Product::KIND_PART)),
            ],
        ];

        foreach (array_keys($request->input('state_prices', [])) as $index) {
            $rules["state_prices.{$index}.min_markup_percent"][] = Rule::when(
                $request->filled("state_prices.{$index}.markup_percent"),
                ["lte:state_prices.{$index}.markup_percent"],
            );
        }

        return $request->validate($rules);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function categoryIdFor(array $validated, ?Product $product): ?int
    {
        $subcategoryId = array_key_exists('product_subcategory_id', $validated)
            ? ($validated['product_subcategory_id'] ?: null)
            : $product?->product_subcategory_id;

        if ($subcategoryId) {
            $parentId = ProductSubcategory::query()->whereKey($subcategoryId)->value('product_category_id');

            if ($parentId) {
                return (int) $parentId;
            }
        }

        $categoryId = array_key_exists('product_category_id', $validated)
            ? ($validated['product_category_id'] ?: null)
            : $product?->product_category_id;

        return $categoryId ? (int) $categoryId : null;
    }

    private function isScifSubcategory(?int $subcategoryId): bool
    {
        if (! $subcategoryId) {
            return false;
        }

        $name = ProductSubcategory::query()->whereKey($subcategoryId)->value('name');

        return is_string($name)
            && in_array(mb_strtolower(trim($name)), [
                'scif compliant hollow metal doors',
                'scif compliant wood veneer doors',
            ], true);
    }

    private function isScifConfigurationSubcategory(?int $subcategoryId): bool
    {
        if (! $subcategoryId) {
            return false;
        }

        $name = ProductSubcategory::query()->whereKey($subcategoryId)->value('name');

        return is_string($name)
            && in_array(mb_strtolower(trim($name)), [
                'scif compliant hollow metal doors',
                'scif compliant wood veneer doors',
            ], true);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function productAttributes(Request $request, array $validated, ?Product $product = null): array
    {
        $type = ProductType::query()->find($validated['product_type_id']);
        $kind = $type?->kind() ?? Product::KIND_PART;
        $isDoor = $kind === Product::KIND_DOOR;
        $isWindow = $kind === Product::KIND_WINDOW;
        $isAssembly = $isDoor || $isWindow;

        $productModel = isset($validated['product_model_id'])
            ? ProductModel::query()->find($validated['product_model_id'])
            : ProductModel::firstOrCreateByName((string) ($validated['name'] ?? ''));

        $subcategoryId = array_key_exists('product_subcategory_id', $validated)
            ? ($validated['product_subcategory_id'] ?: null)
            : $product?->product_subcategory_id;

        $attributes = [
            'manufacturer_id' => $validated['manufacturer_id'],
            'product_type_id' => $validated['product_type_id'],
            'product_category_id' => $this->categoryIdFor($validated, $product),
            'product_subcategory_id' => $subcategoryId,
            'product_model_id' => $productModel?->id,
            'name' => $productModel?->name ?? ($validated['name'] ?? null),
            'abbreviation' => $this->nullableString($validated['abbreviation'] ?? null),
            'sku' => $this->nullableString($validated['sku'] ?? null),
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'rf_shielding' => $isDoor ? ($this->nullableString($validated['rf_shielding'] ?? null)) : null,
            'sci_standard' => $isDoor && $this->isScifSubcategory(
                $subcategoryId ? (int) $subcategoryId : null,
            )
                ? $this->nullableString($validated['sci_standard'] ?? null)
                : null,
            'cam_lift_hinge' => $isDoor && $this->isScifConfigurationSubcategory(
                $subcategoryId ? (int) $subcategoryId : null,
            )
                ? $this->nullableString($validated['cam_lift_hinge'] ?? null)
                : null,
            'stc_rating' => $isWindow && array_key_exists('window_stc_ratings', $validated)
                ? null
                : ($isAssembly ? ($this->nullableString($validated['stc_rating'] ?? null)) : null),
            'ada' => $isDoor ? $this->nullableBoolean($validated['ada'] ?? null) : null,
            'fire_label' => $isDoor ? ($this->nullableString($validated['fire_label'] ?? null)) : null,
            'thickness' => $isWindow && array_key_exists('window_thicknesses', $validated)
                ? null
                : ($isAssembly ? ($this->nullableString($validated['thickness'] ?? null)) : null),
            'area_tested' => $isWindow ? ($this->nullableString($validated['area_tested'] ?? null)) : null,
            'weight' => $isWindow && array_key_exists('window_weights', $validated)
                ? null
                : ($isWindow ? ($validated['weight'] ?? null) : null),
            'window_glass_type_id' => $isWindow && array_key_exists('window_glasses', $validated)
                ? null
                : ($isWindow ? $this->nullableId($validated['window_glass_type_id'] ?? null) : null),
            'window_glazing_type_id' => $isWindow ? $this->nullableId($validated['window_glazing_type_id'] ?? null) : null,
            'window_seal_id' => $isWindow ? $this->nullableId($validated['window_seal_id'] ?? null) : null,
        ];

        return $attributes;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableBoolean(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $value;
    }

    private function nullableId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function storeReusableCatalog(Request $request, string $modelClass, string $label): RedirectResponse
    {
        abort_unless(
            ProductAccess::canCreate($request->user()) || ProductAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = $modelClass::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', "{$label} already exists.");
        }

        $modelClass::create(['name' => $name]);

        return back()->with('success', "{$label} added successfully.");
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function namedCatalogOption(?Model $item): ?array
    {
        if (! $item) {
            return null;
        }

        return [
            'id' => (int) $item->getKey(),
            'name' => (string) $item->getAttribute('name'),
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array<int, array{id: int, name: string}>
     */
    private function namedCatalogOptions(string $modelClass): array
    {
        return $modelClass::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Model $item): array => [
                'id' => (int) $item->getKey(),
                'name' => (string) $item->getAttribute('name'),
            ])
            ->all();
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return list<array{id: int, name: string}>
     */
    private function windowCatalog(string $modelClass, string $table): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        return $this->namedCatalogOptions($modelClass);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function namedRelationList(Product $product, string $relation): array
    {
        if (! $product->relationLoaded($relation)) {
            return [];
        }

        return $product->{$relation}
            ->map(fn (Model $item): array => [
                'id' => (int) $item->getKey(),
                'name' => (string) $item->getAttribute('name'),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  iterable<Product>  $products
     */
    private function attachWindowSpecs(iterable $products): void
    {
        if (! Schema::hasTable('product_window_stc')) {
            return;
        }

        $pending = collect($products)
            ->filter(fn (Product $product): bool => ! $product->relationLoaded('windowStcRatings'))
            ->values();

        if ($pending->isEmpty()) {
            return;
        }

        $loaded = Product::query()
            ->whereIn('id', $pending->pluck('id')->all())
            ->with([
                'windowStcRatings:id,name',
                'windowThicknesses:id,name',
                'windowWeights:id,name',
                'windowClassTypes:id,name',
                ...($this->windowGlassRelation()),
            ])
            ->get()
            ->keyBy('id');

        foreach ($pending as $product) {
            $source = $loaded->get($product->id);

            if (! $source) {
                continue;
            }

            $product->setRelation('windowStcRatings', $source->windowStcRatings);
            $product->setRelation('windowThicknesses', $source->windowThicknesses);
            $product->setRelation('windowWeights', $source->windowWeights);
            $product->setRelation('windowClassTypes', $source->windowClassTypes);
            if ($source->relationLoaded('windowGlasses')) {
                $product->setRelation('windowGlasses', $source->windowGlasses);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function windowGlassRelation(): array
    {
        return Schema::hasTable('product_window_glass') ? ['windowGlasses:id,name'] : [];
    }

    private function syncTaxState(?int $taxStateId): ?int
    {
        if (! $taxStateId) {
            return null;
        }

        $taxState = TaxState::query()->find($taxStateId);

        return $taxState?->id;
    }

    private function resolvedTaxRate(mixed $override, mixed $stateRate): ?float
    {
        $rate = $override ?? $stateRate;

        return $rate === null || $rate === '' ? null : (float) $rate;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncRelatedCatalogs(Product $product, array $validated): void
    {
        if (array_key_exists('parts', $validated)) {
            $this->syncParts($product, $validated['parts'] ?? []);
        }

        if (array_key_exists('constructions', $validated)) {
            $this->syncConstructions($product, $validated['constructions'] ?? []);
        }

        if (array_key_exists('configurations', $validated)) {
            $this->syncConfigurations($product, $validated['configurations'] ?? []);
        }

        if (array_key_exists('frames', $validated)) {
            $this->syncFrames($product, $validated['frames'] ?? []);
        }

        if (array_key_exists('panels', $validated)) {
            $this->syncPanels($product, $validated['panels'] ?? []);
        }

        if (array_key_exists('finishes', $validated)) {
            $this->syncFinishes($product, $validated['finishes'] ?? []);
        }

        if (array_key_exists('hinges', $validated)) {
            $this->syncHinges($product, $validated['hinges'] ?? []);
        }

        if (array_key_exists('sound_seals', $validated)) {
            $this->syncSoundSeals($product, $validated['sound_seals'] ?? []);
        }

        if (array_key_exists('vision_lights', $validated)) {
            $this->syncVisionLights($product, $validated['vision_lights'] ?? []);
        }

        if (array_key_exists('thresholds', $validated)) {
            $this->syncThresholds($product, $validated['thresholds'] ?? []);
        }

        if (array_key_exists('handings', $validated)) {
            $this->syncHandings($product, $validated['handings'] ?? []);
        }

        $this->syncWindowSpecifications($product, $validated);

        if (array_key_exists('state_prices', $validated)) {
            $this->syncStatePrices($product, $validated['state_prices'] ?? []);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncWindowSpecifications(Product $product, array $validated): void
    {
        if (! Schema::hasTable('product_window_stc')) {
            return;
        }

        if (! $product->isWindow()) {
            $product->windowStcRatings()->sync([]);
            $product->windowThicknesses()->sync([]);
            $product->windowWeights()->sync([]);
            $product->windowClassTypes()->sync([]);
            if (Schema::hasTable('product_window_glass')) {
                $product->windowGlasses()->sync([]);
            }

            return;
        }

        $this->syncWindowIds($product, 'windowStcRatings', $validated, 'window_stc_ratings', 'stc_rating_id');
        $this->syncWindowIds($product, 'windowThicknesses', $validated, 'window_thicknesses', 'thickness_id');
        $this->syncWindowIds($product, 'windowWeights', $validated, 'window_weights', 'weight_id');
        $this->syncWindowIds($product, 'windowClassTypes', $validated, 'window_class_types', 'class_type_id');
        if (Schema::hasTable('product_window_glass')) {
            $this->syncWindowIds($product, 'windowGlasses', $validated, 'window_glasses', 'glass_type_id');
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncWindowIds(
        Product $product,
        string $relation,
        array $validated,
        string $key,
        string $idKey,
    ): void {
        if (! array_key_exists($key, $validated)) {
            return;
        }

        $ids = collect($validated[$key] ?? [])
            ->pluck($idKey)
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->{$relation}()->sync($ids);
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     */
    private function syncParts(Product $product, array $parts): void
    {
        if (! $product->isAssembly()) {
            $product->parts()->sync([]);

            return;
        }

        $partIds = collect($parts)
            ->pluck('part_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === $product->id)
            ->unique()
            ->values()
            ->all();

        $product->parts()->sync($partIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $constructions
     */
    private function syncConstructions(Product $product, array $constructions): void
    {
        if (! $product->isDoor()) {
            $product->constructions()->sync([]);

            return;
        }

        $constructionIds = collect($constructions)
            ->pluck('construction_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->constructions()->sync($constructionIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $configurations
     */
    private function syncConfigurations(Product $product, array $configurations): void
    {
        if (! $product->isDoor()) {
            $product->configurations()->sync([]);

            return;
        }

        $configurationIds = collect($configurations)
            ->pluck('configuration_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->configurations()->sync($configurationIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $frames
     */
    private function syncFrames(Product $product, array $frames): void
    {
        if (! $product->isDoor()) {
            $product->frames()->sync([]);

            return;
        }

        $frameIds = collect($frames)
            ->pluck('frame_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->frames()->sync($frameIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $panels
     */
    private function syncPanels(Product $product, array $panels): void
    {
        if (! $product->isDoor()) {
            $product->panels()->sync([]);

            return;
        }

        $panelIds = collect($panels)
            ->pluck('panel_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->panels()->sync($panelIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $finishes
     */
    private function syncFinishes(Product $product, array $finishes): void
    {
        if (! $product->isDoor() && ! $product->isWindow()) {
            $product->finishes()->sync([]);

            return;
        }

        $finishIds = collect($finishes)
            ->pluck('finish_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->finishes()->sync($finishIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $hinges
     */
    private function syncHinges(Product $product, array $hinges): void
    {
        if (! $product->isDoor()) {
            $product->hinges()->sync([]);

            return;
        }

        $hingeIds = collect($hinges)
            ->pluck('hinge_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->hinges()->sync($hingeIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $soundSeals
     */
    private function syncSoundSeals(Product $product, array $soundSeals): void
    {
        if (! $product->isDoor()) {
            $product->soundSeals()->sync([]);

            return;
        }

        $sealIds = collect($soundSeals)
            ->pluck('sound_seal_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->soundSeals()->sync($sealIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $visionLights
     */
    private function syncVisionLights(Product $product, array $visionLights): void
    {
        if (! $product->isDoor()) {
            $product->visionLights()->sync([]);

            return;
        }

        $lightIds = collect($visionLights)
            ->pluck('vision_light_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->visionLights()->sync($lightIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $thresholds
     */
    private function syncThresholds(Product $product, array $thresholds): void
    {
        if (! $product->isDoor()) {
            $product->thresholds()->sync([]);

            return;
        }

        $thresholdIds = collect($thresholds)
            ->pluck('threshold_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->thresholds()->sync($thresholdIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $handings
     */
    private function syncHandings(Product $product, array $handings): void
    {
        if (! $product->isDoor()) {
            $product->handings()->sync([]);

            return;
        }

        $handingIds = collect($handings)
            ->pluck('handing_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->handings()->sync($handingIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $statePrices
     */
    private function syncStatePrices(Product $product, array $statePrices): void
    {
        if (! $product->isAssembly()) {
            $product->statePrices()->delete();

            return;
        }

        $keptStateIds = [];

        foreach ($statePrices as $row) {
            $taxStateId = $this->syncTaxState(
                isset($row['tax_state_id']) ? (int) $row['tax_state_id'] : null,
            );

            if (! $taxStateId || in_array($taxStateId, $keptStateIds, true)) {
                continue;
            }

            $product->statePrices()->updateOrCreate(
                ['tax_state_id' => $taxStateId],
                [
                    'tax_rate' => $row['tax_rate'] ?? null,
                    'price' => $row['price'] ?? null,
                    'markup_percent' => $row['markup_percent'] ?? null,
                    'min_markup_percent' => $row['min_markup_percent'] ?? null,
                ],
            );

            $keptStateIds[] = $taxStateId;
        }

        if ($keptStateIds === []) {
            $product->statePrices()->delete();

            return;
        }

        $product->statePrices()->whereNotIn('tax_state_id', $keptStateIds)->delete();
    }

    /**
     * @param  array<string, mixed>|null  $overview
     */
    private function loadProductPage(Product $product, ?array $overview): void
    {
        if ($overview !== null) {
            ProductViews::hydrate($product, $overview);
        } else {
            $product->load($this->productPageRelations());
        }

        $this->attachWindowSpecs([$product]);
    }

    /**
     * @return list<string>
     */
    private function productPageRelations(): array
    {
        return [
            'manufacturer:id,name',
            'productModel:id,name',
            'productType:id,name,allows_parts',
            'category:id,name',
            'subcategory:id,name,kind,product_category_id',
            'parts:id,name,abbreviation,description',
            'doors:id,name,abbreviation',
            'constructions:id,name',
            'configurations:id,name',
            'frames:id,name',
            'panels:id,name',
            'finishes:id,name',
            'hinges:id,name',
            'soundSeals:id,name',
            'visionLights:id,name',
            'thresholds:id,name',
            'handings:id,name',
            'glassType:id,name',
            'glazingType:id,name',
            'seal:id,name',
            'statePrices.taxState:id,name,rate',
            'creator:id,name',
            'editor:id,name',
            'operations.user:id,name',
            'productKind:id,name',
            'productSciStandard:id,name',
            'productCamLiftHinge:id,name',
            'productStcRating:id,name',
            'productFireLabel:id,name',
            'productThickness:id,name',
            'windowStcRatings:id,name',
            'windowThicknesses:id,name',
            'windowWeights:id,name',
            'windowClassTypes:id,name',
            'windowGlasses:id,name',
        ];
    }

    /**
     * @return Builder<Product>
     */
    private function productListingQuery(Request $request): Builder
    {
        $search = (string) $request->query('search', '');
        $typeId = (int) $request->query('type', 0);
        $categoryId = (int) $request->query('category', 0);
        $subcategoryId = (int) $request->query('subcategory', 0);

        return Product::query()
            ->when(! ProductViews::ready(), fn ($query) => $query->with($this->productPageRelations()))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('abbreviation', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhere('rf_shielding', 'like', "%{$search}%")
                        ->orWhereHas('productSciStandard', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('productCamLiftHinge', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('productStcRating', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('productFireLabel', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhere('area_tested', 'like', "%{$search}%")
                        ->orWhere('weight', 'like', "%{$search}%")
                        ->orWhereHas('productModel', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('manufacturer', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('productType', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('category', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('subcategory', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('parts', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('constructions', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('configurations', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('handings', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('glassType', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('glazingType', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('seal', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('statePrices.taxState', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($typeId > 0, fn ($query) => $query->where('product_type_id', $typeId))
            ->when($categoryId > 0, fn ($query) => $query->where('product_category_id', $categoryId))
            ->when($subcategoryId > 0, fn ($query) => $query->where('product_subcategory_id', $subcategoryId))
            ->tap(fn (Builder $query) => $this->applyDoorSpecFilters($query, $request));
    }

    /**
     * Exact door-catalog filters. Each selected value must be on the product.
     *
     * @return array<string, int|string>
     */
    private function doorSpecFilters(Request $request): array
    {
        $filters = [];

        foreach (array_keys($this->doorSpecRelations()) as $param) {
            $id = (int) $request->query($param, 0);
            $filters[$param] = $id > 0 ? $id : '';
        }

        return $filters;
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function applyDoorSpecFilters(Builder $query, Request $request): void
    {
        foreach ($this->doorSpecRelations() as $param => $relation) {
            $id = (int) $request->query($param, 0);

            if ($id < 1) {
                continue;
            }

            $query->whereHas($relation, function ($related) use ($id): void {
                $related->whereKey($id);
            });
        }
    }

    /**
     * @return array<string, string>
     */
    private function doorSpecRelations(): array
    {
        return [
            'configuration' => 'configurations',
            'handing' => 'handings',
            'frame' => 'frames',
            'panel' => 'panels',
            'finish' => 'finishes',
            'hinge' => 'hinges',
            'sound_seal' => 'soundSeals',
            'vision_light' => 'visionLights',
            'threshold' => 'thresholds',
        ];
    }

    private function catalogDocument(Request $request): ProductCatalogDocument
    {
        $typeId = (int) $request->query('type', 0);
        $type = $typeId > 0 ? ProductType::query()->find($typeId) : null;

        $products = $this->productListingQuery($request)->orderBy('name')->get();
        $overview = ProductViews::forProducts(
            $products->pluck('id')->map(fn ($id): int => (int) $id)->all(),
        );
        $products->each(function (Product $product) use ($overview): void {
            if (isset($overview[$product->id])) {
                ProductViews::hydrate($product, $overview[$product->id]);
            }
        });
        $this->attachWindowSpecs($products);

        return new ProductCatalogDocument(
            products: $products,
            company: Company::query()->where('is_active', true)->latest()->first(),
            user: $request->user(),
            search: (string) $request->query('search', ''),
            typeId: $typeId > 0 ? $typeId : null,
            typeName: $type?->name,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Product $product, bool $summary = false, ?array $doorOverview = null): array
    {
        $payload = [
            'id' => $product->id,
            'uuid' => $product->uuid,
            'manufacturer_id' => $product->manufacturer_id,
            'manufacturer' => $product->relationLoaded('manufacturer')
                ? $this->namedCatalogOption($product->manufacturer)
                : null,
            'product_type_id' => $product->product_type_id,
            'product_category_id' => $product->product_category_id,
            'category' => $product->relationLoaded('category') && $product->category
                ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                ]
                : null,
            'product_subcategory_id' => $product->product_subcategory_id,
            'subcategory' => $product->relationLoaded('subcategory') && $product->subcategory
                ? [
                    'id' => $product->subcategory->id,
                    'name' => $product->subcategory->name,
                    'product_category_id' => $product->subcategory->product_category_id,
                    'kind' => $product->subcategory->kind,
                ]
                : null,
            'type' => $product->relationLoaded('productType') && $product->productType
                ? [
                    'id' => $product->productType->id,
                    'name' => $product->productType->name,
                    'allows_parts' => $product->productType->allows_parts,
                    'kind' => $product->productType->kind(),
                ]
                : null,
            'product_model_id' => $product->product_model_id,
            'model' => $product->relationLoaded('productModel')
                ? $this->namedCatalogOption($product->productModel)
                : null,
            'name' => $product->name,
            'abbreviation' => $product->abbreviation,
            'sku' => $product->sku,
            'configurations' => $product->relationLoaded('configurations')
                ? $product->configurations
                    ->map(fn (DoorConfiguration $configuration): array => [
                        'id' => $configuration->id,
                        'name' => $configuration->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'frames' => $product->relationLoaded('frames')
                ? $product->frames
                    ->map(fn (DoorFrame $frame): array => [
                        'id' => $frame->id,
                        'name' => $frame->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'panels' => $product->relationLoaded('panels')
                ? $product->panels
                    ->map(fn (DoorPanel $panel): array => [
                        'id' => $panel->id,
                        'name' => $panel->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'finishes' => $product->relationLoaded('finishes')
                ? $product->finishes
                    ->map(fn (DoorFinish $finish): array => [
                        'id' => $finish->id,
                        'name' => $finish->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'hinges' => $product->relationLoaded('hinges')
                ? $product->hinges
                    ->map(fn (DoorHinge $hinge): array => [
                        'id' => $hinge->id,
                        'name' => $hinge->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'sound_seals' => $product->relationLoaded('soundSeals')
                ? $product->soundSeals
                    ->map(fn (DoorSoundSeal $seal): array => [
                        'id' => $seal->id,
                        'name' => $seal->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'vision_lights' => $product->relationLoaded('visionLights')
                ? $product->visionLights
                    ->map(fn (DoorVisionLight $light): array => [
                        'id' => $light->id,
                        'name' => $light->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'thresholds' => $product->relationLoaded('thresholds')
                ? $product->thresholds
                    ->map(fn (DoorThreshold $threshold): array => [
                        'id' => $threshold->id,
                        'name' => $threshold->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'handings' => $product->relationLoaded('handings')
                ? $product->handings
                    ->map(fn (DoorHanding $handing): array => [
                        'id' => $handing->id,
                        'name' => $handing->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'kind' => $product->relationLoaded('productKind') ? $product->kind : null,
            'description' => $summary ? null : $product->description,
            'notes' => $summary ? null : $product->notes,
            'rf_shielding' => $summary ? null : $product->rf_shielding,
            'sci_standard' => $product->relationLoaded('productSciStandard') ? $product->sci_standard : null,
            'cam_lift_hinge' => $product->relationLoaded('productCamLiftHinge') ? $product->cam_lift_hinge : null,
            'stc_rating' => $product->relationLoaded('productStcRating') ? $product->stc_rating : null,
            'ada' => $product->ada === null ? null : (bool) $product->ada,
            'fire_label' => $product->relationLoaded('productFireLabel') ? $product->fire_label : null,
            'thickness' => $product->relationLoaded('productThickness') ? $product->thickness : null,
            'area_tested' => $product->area_tested,
            'weight' => $product->weight,
            'window_stc_ratings' => $this->namedRelationList($product, 'windowStcRatings'),
            'window_thicknesses' => $this->namedRelationList($product, 'windowThicknesses'),
            'window_weights' => $this->namedRelationList($product, 'windowWeights'),
            'window_class_types' => $this->namedRelationList($product, 'windowClassTypes'),
            'window_glasses' => $this->namedRelationList($product, 'windowGlasses'),
            'window_glass_type_id' => $product->window_glass_type_id,
            'window_glazing_type_id' => $product->window_glazing_type_id,
            'window_seal_id' => $product->window_seal_id,
            'glass_type' => $product->relationLoaded('glassType')
                ? $this->namedCatalogOption($product->glassType)
                : null,
            'glazing_type' => $product->relationLoaded('glazingType')
                ? $this->namedCatalogOption($product->glazingType)
                : null,
            'seal' => $product->relationLoaded('seal')
                ? $this->namedCatalogOption($product->seal)
                : null,
            'state_prices' => $product->relationLoaded('statePrices')
                ? $product->statePrices
                    ->map(fn (ProductStatePrice $statePrice): array => [
                        'id' => $statePrice->id,
                        'tax_state_id' => $statePrice->tax_state_id,
                        'tax_state' => $statePrice->taxState
                            ? [
                                'id' => $statePrice->taxState->id,
                                'name' => $statePrice->taxState->name,
                                'abbreviation' => $statePrice->taxState->abbreviation(),
                                'rate' => $statePrice->taxState->rate === null
                                    ? null
                                    : (float) $statePrice->taxState->rate,
                            ]
                            : null,
                        'tax_rate' => $this->resolvedTaxRate($statePrice->tax_rate, $statePrice->taxState?->rate),
                        'price' => $statePrice->price,
                        'markup_percent' => $statePrice->markup_percent,
                        'min_markup_percent' => $summary ? null : $statePrice->min_markup_percent,
                    ])
                    ->values()
                    ->all()
                : [],
            'constructions' => $product->relationLoaded('constructions')
                ? $product->constructions
                    ->map(fn (DoorConstruction $construction): array => [
                        'id' => $construction->id,
                        'name' => $construction->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'part_count' => $product->relationLoaded('parts') ? $product->parts->count() : 0,
            'door_count' => $product->relationLoaded('doors') ? $product->doors->count() : 0,
            'parts' => $product->relationLoaded('parts')
                ? $product->parts
                ->map(fn (Product $part): array => [
                    'id' => $part->id,
                    'name' => $part->name,
                    'abbreviation' => $part->abbreviation,
                    'description' => $summary ? null : $part->description,
                ])
                ->values()
                ->all()
                : [],
            'doors' => $summary || ! $product->relationLoaded('doors')
                ? []
                : $product->doors
                    ->map(fn (Product $door): array => [
                        'id' => $door->id,
                        'name' => $door->name,
                        'abbreviation' => $door->abbreviation,
                    ])
                    ->values()
                    ->all(),
            'created_on' => $product->created_at?->format('m/d/Y'),
            'updated_on' => $product->updated_at?->format('m/d/Y'),
            'created_by_name' => $product->relationLoaded('creator') ? $product->creator?->name : null,
            'updated_by_name' => $product->relationLoaded('editor') ? $product->editor?->name : null,
            'operations' => $product->relationLoaded('operations')
                ? $product->operations
                    ->map(fn (ProductOperation $operation): array => [
                        'id' => $operation->id,
                        'operation' => $operation->operation,
                        'user_id' => $operation->user_id,
                        'user_name' => $operation->user?->name,
                        'happened_on' => $operation->created_at?->format('m/d/Y'),
                    ])
                    ->values()
                    ->all()
                : [],
        ];

        return $this->applyDoorOverview($payload, $doorOverview);
    }

    /**
     * Product pages read one-to-many choices, dates, and the operation
     * history from the MySQL view. Each related list is JSON.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $doorOverview
     * @return array<string, mixed>
     */
    private function applyDoorOverview(array $payload, ?array $doorOverview): array
    {
        if ($doorOverview === null) {
            return $payload;
        }

        foreach ([
            'configurations',
            'frames',
            'panels',
            'finishes',
            'hinges',
            'sound_seals',
            'vision_lights',
            'thresholds',
            'handings',
            'constructions',
        ] as $key) {
            $payload[$key] = $doorOverview[$key] ?? [];
        }

        foreach (['kind', 'sci_standard', 'cam_lift_hinge', 'stc_rating', 'fire_label', 'thickness', 'sku', 'abbreviation'] as $key) {
            if (array_key_exists($key, $doorOverview)) {
                $payload[$key] = $doorOverview[$key];
            }
        }

        $payload['ada'] = $doorOverview['ada'] ?? null;

        foreach (['parts', 'state_prices', 'operations'] as $key) {
            if (array_key_exists($key, $doorOverview)) {
                $payload[$key] = $doorOverview[$key];
            }
        }

        if (array_key_exists('parts', $doorOverview)) {
            $payload['part_count'] = count($doorOverview['parts']);
        }

        if (array_key_exists('doors', $doorOverview)) {
            $payload['doors'] = $doorOverview['doors'];
            $payload['door_count'] = count($doorOverview['doors']);
        }

        foreach (['created_on', 'updated_on', 'created_by_name', 'updated_by_name'] as $key) {
            if (! empty($doorOverview[$key])) {
                $payload[$key] = $doorOverview[$key];
            }
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function options(?User $user, ?Product $product = null): array
    {
        ProductType::ensureCanonical();

        $lists = ProductCatalogOptions::lists();

        if ($lists !== null) {
            return $this->finishCatalogOptions($lists, $user, $product);
        }

        return [
            'categories' => ProductCategory::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (ProductCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                ])
                ->all(),
            'subcategories' => ProductSubcategory::query()
                ->select([
                    'product_subcategories.id',
                    'product_subcategories.name',
                    'product_subcategories.kind',
                    'product_subcategories.product_category_id',
                ])
                ->join('product_categories', 'product_categories.id', '=', 'product_subcategories.product_category_id')
                ->orderBy('product_categories.sort_order')
                ->orderBy('product_subcategories.sort_order')
                ->orderBy('product_subcategories.name')
                ->get()
                ->map(fn (ProductSubcategory $subcategory): array => [
                    'id' => $subcategory->id,
                    'name' => $subcategory->name,
                    'product_category_id' => $subcategory->product_category_id,
                    'kind' => $subcategory->kind,
                ])
                ->all(),
            'types' => ProductType::query()
                ->whereIn('name', ProductType::canonicalNames())
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'allows_parts', 'sort_order'])
                ->map(fn (ProductType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'allows_parts' => $type->allows_parts,
                    'kind' => $type->kind(),
                ])
                ->all(),
            'models' => ProductModel::query()
                ->with('product:id,product_model_id')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (ProductModel $model): array => [
                    'id' => $model->id,
                    'name' => $model->name,
                    'in_use' => $model->product !== null
                        && $model->product->id !== $product?->id,
                ])
                ->all(),
            'manufacturers' => Manufacturer::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Manufacturer $manufacturer): array => [
                    'id' => $manufacturer->id,
                    'name' => $manufacturer->name,
                ])
                ->all(),
            'thicknesses' => ProductThickness::query()->orderBy('name')->pluck('name')->all(),
            'sciStandards' => ProductSciStandard::query()->orderBy('name')->pluck('name')->all(),
            'camLiftHinges' => ProductCamLiftHinge::query()->orderBy('name')->pluck('name')->all(),
            'stcRatings' => ProductStcRating::query()->orderBy('name')->pluck('name')->all(),
            'fireLabels' => ProductFireLabel::query()->orderBy('name')->pluck('name')->all(),
            'frames' => $this->namedCatalogOptions(DoorFrame::class),
            'panels' => $this->namedCatalogOptions(DoorPanel::class),
            'finishes' => $this->namedCatalogOptions(DoorFinish::class),
            'hinges' => $this->namedCatalogOptions(DoorHinge::class),
            'soundSeals' => $this->namedCatalogOptions(DoorSoundSeal::class),
            'visionLights' => $this->namedCatalogOptions(DoorVisionLight::class),
            'thresholds' => $this->namedCatalogOptions(DoorThreshold::class),
            'configurations' => DoorConfiguration::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (DoorConfiguration $configuration): array => [
                    'id' => $configuration->id,
                    'name' => $configuration->name,
                ])
                ->all(),
            'handings' => $this->namedCatalogOptions(DoorHanding::class),
            'constructions' => $this->namedCatalogOptions(DoorConstruction::class),
            'glassTypes' => $this->namedCatalogOptions(WindowGlassType::class),
            'glazingTypes' => $this->namedCatalogOptions(WindowGlazingType::class),
            'seals' => $this->namedCatalogOptions(WindowSeal::class),
            'windowStcRatings' => $this->windowCatalog(ProductStcRating::class, 'product_stc_ratings'),
            'windowThicknesses' => $this->windowCatalog(ProductThickness::class, 'product_thicknesses'),
            'windowWeights' => $this->windowCatalog(ProductWeight::class, 'product_weights'),
            'windowClassTypes' => $this->windowCatalog(ProductClassType::class, 'product_class_types'),
            'parts' => Product::query()
                ->whereKind(Product::KIND_PART)
                ->when($product, fn ($query) => $query->where('id', '!=', $product->id))
                ->orderBy('name')
                ->get(['id', 'name', 'abbreviation', 'description'])
                ->map(fn (Product $part): array => [
                    'id' => $part->id,
                    'name' => $part->name,
                    'abbreviation' => $part->abbreviation,
                    'description' => $part->description,
                    'kind' => Product::KIND_PART,
                ])
                ->all(),
            'catalogImages' => $this->catalogImages(),
            'taxStates' => TaxState::query()
                ->orderBy('name')
                ->get(['id', 'name', 'rate'])
                ->map(fn (TaxState $taxState): array => [
                    'id' => $taxState->id,
                    'name' => $taxState->name,
                    'abbreviation' => $taxState->abbreviation(),
                    'rate' => $taxState->rate === null ? null : (float) $taxState->rate,
                ])
                ->all(),
            'can' => $this->productAbilities($user),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function finishCatalogOptions(array $options, ?User $user, ?Product $product): array
    {
        $currentId = $product?->id;
        $options['models'] = array_map(function (array $model) use ($currentId): array {
            $usedBy = $model['product_id'] ?? null;
            unset($model['product_id']);
            $model['in_use'] = $usedBy !== null && (int) $usedBy !== $currentId;

            return $model;
        }, $options['models'] ?? []);
        $options['parts'] = array_values(array_filter(
            $options['parts'] ?? [],
            fn (array $part): bool => $currentId === null || (int) $part['id'] !== $currentId,
        ));
        $options['catalogImages'] = $this->catalogImages();
        $options['windowStcRatings'] = $this->windowCatalog(ProductStcRating::class, 'product_stc_ratings');
        $options['windowThicknesses'] = $this->windowCatalog(ProductThickness::class, 'product_thicknesses');
        $options['windowWeights'] = $this->windowCatalog(ProductWeight::class, 'product_weights');
        $options['windowClassTypes'] = $this->windowCatalog(ProductClassType::class, 'product_class_types');
        $options['can'] = $this->productAbilities($user);

        return $options;
    }

    /**
     * @return list<array{product_category_id: int, product_subcategory_id: int, manufacturer_id: int, url: string, preview_url: string}>
     */
    private function catalogImages(): array
    {
        if (! Schema::hasTable('product_catalog_images')) {
            return [];
        }

        return ProductCatalogImage::query()
            ->orderBy('id')
            ->get()
            ->map(fn (ProductCatalogImage $image): array => [
                'product_category_id' => (int) $image->product_category_id,
                'product_subcategory_id' => (int) $image->product_subcategory_id,
                'manufacturer_id' => (int) $image->manufacturer_id,
                'url' => $image->url(),
                'preview_url' => $image->previewUrl(),
            ])
            ->all();
    }

    /**
     * @return array{create: bool, update: bool, delete: bool}
     */
    private function productAbilities(?User $user): array
    {
        return [
            'create' => $user ? ProductAccess::canCreate($user) : false,
            'update' => $user ? ProductAccess::canUpdate($user) : false,
            'delete' => $user ? ProductAccess::canDelete($user) : false,
        ];
    }

    private function productIdentityTaken(string $name, Request $request, ?Product $product = null): bool
    {
        $manufacturerId = $request->filled('manufacturer_id')
            ? (int) $request->input('manufacturer_id')
            : null;
        $categoryId = $request->filled('product_category_id')
            ? (int) $request->input('product_category_id')
            : null;
        $subcategoryId = $request->filled('product_subcategory_id')
            ? (int) $request->input('product_subcategory_id')
            : null;

        return $this->modelNameTaken(
            $name,
            $manufacturerId,
            $this->categoryIdFor([
                'product_category_id' => $categoryId,
                'product_subcategory_id' => $subcategoryId,
            ], $product),
            $subcategoryId,
            $product,
        );
    }

    private function modelNameTaken(
        string $name,
        ?int $manufacturerId,
        ?int $categoryId,
        ?int $subcategoryId,
        ?Product $product = null,
    ): bool {
        $normalized = mb_strtolower(trim($name));

        if ($normalized === '' || ! $manufacturerId) {
            return false;
        }

        return Product::query()
            ->where('manufacturer_id', $manufacturerId)
            ->when(
                $categoryId,
                fn (Builder $query) => $query->where('product_category_id', $categoryId),
                fn (Builder $query) => $query->whereNull('product_category_id'),
            )
            ->when(
                $subcategoryId,
                fn (Builder $query) => $query->where('product_subcategory_id', $subcategoryId),
                fn (Builder $query) => $query->whereNull('product_subcategory_id'),
            )
            ->whereRaw('LOWER(name) = ?', [$normalized])
            ->when($product, fn (Builder $query) => $query->whereKeyNot($product->id))
            ->exists();
    }
}
