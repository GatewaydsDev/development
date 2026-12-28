<?php

use App\Models\DoorConfiguration;
use App\Support\ProductSecureStore;
use App\Models\DoorConstruction;
use App\Models\DoorFinish;
use App\Models\DoorHinge;
use App\Models\DoorSoundSeal;
use App\Models\DoorThreshold;
use App\Models\DoorVisionLight;
use App\Models\DoorFrame;
use App\Models\DoorHanding;
use App\Models\DoorPanel;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ProductCatalogImage;
use App\Models\ProductCategory;
use App\Models\ProductKind;
use App\Models\ProductCamLiftHinge;
use App\Models\ProductClassType;
use App\Models\ProductSciStandard;
use App\Models\ProductStcRating;
use App\Models\ProductThickness;
use App\Models\ProductWeight;
use Illuminate\Support\Facades\Schema;
use App\Models\ProductOperation;
use App\Models\ProductSubcategory;
use App\Models\ProductModel;
use App\Models\ProductType;
use App\Models\TaxState;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\WindowGlassType;
use App\Models\WindowGlazingType;
use App\Models\WindowSeal;
use Inertia\Testing\AssertableInertia as Assert;

function productAdmin(): User
{
    $level = UserLevel::firstOrCreate([
        'name' => UserLevel::SUPER_ADMIN,
    ]);

    return User::factory()->create([
        'level_id' => $level->id,
    ]);
}

test('the create product page includes reusable part options', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->get(route('admin.products.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Create')
            ->has('options.categories', 5)
            ->where('options.categories.0.name', 'Acoustical & SCIF')
            ->where('options.categories.1.name', 'Bullet & Forced Entry')
            ->where('options.categories.2.name', 'Radio Frequency')
            ->where('options.categories.3.name', 'Blast & Pressure')
            ->where('options.categories.4.name', '705 Door & Lock Package')
            ->has('options.subcategories', 6)
            ->where('options.subcategories.0.name', 'Acoustical Hollow Metal Doors')
            ->where('options.subcategories.0.kind', 'door')
            ->where('options.subcategories.1.name', 'Acoustical Wood Veneer Doors')
            ->where('options.subcategories.2.name', 'SCIF Compliant Hollow Metal Doors')
            ->where('options.subcategories.3.name', 'SCIF Compliant Wood Veneer Doors')
            ->where('options.subcategories.4.name', 'Acoustical Windows')
            ->where('options.subcategories.4.kind', 'window')
            ->where('options.subcategories.5.name', 'Door and Lock All in One Box')
            ->where('options.subcategories.5.kind', 'door')
            ->has('options.types')
            ->where('options.types.0.name', 'Door')
            ->where('options.types.1.name', 'Window')
            ->where('options.types.2.name', 'Part')
            ->has('options.manufacturers')
            ->has('options.models')
            ->has('options.constructions')
            ->has('options.configurations')
            ->has('options.frames')
            ->has('options.panels')
            ->has('options.finishes')
            ->has('options.hinges')
            ->has('options.soundSeals')
            ->has('options.visionLights')
            ->has('options.thresholds')
            ->has('options.handings')
            ->has('options.glassTypes')
            ->has('options.glazingTypes')
            ->has('options.seals')
            ->has('options.taxStates')
            ->has('options.parts')
        );
});

test('the product list filters a door by handing and frame together', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Filter Co']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $left = DoorHanding::query()->where('name', 'Left Hand')->firstOrFail();
    $right = DoorHanding::query()->where('name', 'Right Hand')->firstOrFail();
    $slipIn = DoorFrame::query()->where('name', 'Slip-in with trim')->firstOrFail();

    $match = Product::create([
        'name' => 'Filter Match Door',
        'kind' => Product::KIND_DOOR,
        'product_type_id' => $doorType->id,
        'manufacturer_id' => $manufacturer->id,
    ]);
    $match->handings()->sync([$left->id]);
    $match->frames()->sync([$slipIn->id]);

    $other = Product::create([
        'name' => 'Filter Other Door',
        'kind' => Product::KIND_DOOR,
        'product_type_id' => $doorType->id,
        'manufacturer_id' => $manufacturer->id,
    ]);
    $other->handings()->sync([$right->id]);
    $other->frames()->sync([$slipIn->id]);

    $this->actingAs($admin)
        ->get(route('admin.products.index', [
            'handing' => $left->id,
            'frame' => $slipIn->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->where('filters.specs.handing', $left->id)
            ->where('filters.specs.frame', $slipIn->id)
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Filter Match Door')
        );
});

test('the product list shows five products per page', function () {
    $admin = productAdmin();

    foreach (range(1, 6) as $number) {
        Product::create([
            'name' => "Page door {$number}",
            'kind' => Product::KIND_DOOR,
        ]);
    }

    $this->actingAs($admin)
        ->get(route('admin.products.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.per_page', 5)
            ->where('products.per_page', 5)
            ->has('products.data', 5)
        );

    $this->actingAs($admin)
        ->get(route('admin.products.index', ['per_page' => 10]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.per_page', 10)
            ->where('products.per_page', 10)
            ->has('products.data', 6)
        );
});

test('the product list is ordered by id', function () {
    $admin = productAdmin();
    $first = Product::create(['name' => 'Zebra Door', 'kind' => Product::KIND_DOOR]);
    $second = Product::create(['name' => 'Aardvark Door', 'kind' => Product::KIND_DOOR]);

    $this->actingAs($admin)
        ->get(route('admin.products.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->where('products.data.0.id', $first->id)
            ->where('products.data.1.id', $second->id)
        );
});

test('a product stores the selected category', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Door Systems']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $subcategory = ProductSubcategory::query()->where('name', 'SCIF Compliant Hollow Metal Doors')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $subcategory->product_category_id,
            'product_subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'SCIF Door',
        ])
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', 'SCIF Door')->firstOrFail();

    expect($product->product_category_id)->toBe($subcategory->product_category_id);
    expect($product->product_subcategory_id)->toBe($subcategory->id);
    expect($product->category?->name)->toBe('Acoustical & SCIF');
    expect($product->subcategory?->kind)->toBe('door');
});

test('a scif door stores one sci standard that other doors can reuse', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Door Systems']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $subcategory = ProductSubcategory::query()->where('name', 'SCIF Compliant Hollow Metal Doors')->firstOrFail();
    $woodVeneer = ProductSubcategory::query()->where('name', 'SCIF Compliant Wood Veneer Doors')->firstOrFail();
    $other = ProductSubcategory::query()
        ->where('kind', 'door')
        ->whereRaw('LOWER(name) not in (?, ?)', [
            'scif compliant hollow metal doors',
            'scif compliant wood veneer doors',
        ])
        ->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $subcategory->product_category_id,
            'product_subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'SCIF Standard Door',
            'sci_standard' => 'ICD 705',
        ])
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', 'SCIF Standard Door')->firstOrFail();

    expect($product->sci_standard)->toBe('ICD 705');
    expect($product->productSciStandard?->name)->toBe('ICD 705');
    expect(Schema::hasColumn('products', 'sci_standard'))->toBeFalse();
    expect(Schema::hasColumn('products', 'sci_standard_id'))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.products.edit', $product))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.sci_standard', 'ICD 705')
            ->where('options.sciStandards', ['ICD 705'])
        );

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $subcategory->product_category_id,
            'product_subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Second SCIF Standard Door',
            'sci_standard' => 'icd 705',
        ])
        ->assertSessionHasNoErrors();

    $second = Product::query()->where('name', 'Second SCIF Standard Door')->firstOrFail();

    expect($second->sci_standard_id)->toBe($product->sci_standard_id);
    expect(ProductSciStandard::query()->count())->toBe(1);

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $other->product_category_id,
            'product_subcategory_id' => $other->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Plain Hollow Metal Door',
            'sci_standard' => 'ICD 705',
        ])
        ->assertSessionHasNoErrors();

    $plain = Product::query()->where('name', 'Plain Hollow Metal Door')->firstOrFail();

    expect($plain->sci_standard)->toBeNull();
    expect(ProductSciStandard::query()->count())->toBe(1);

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $woodVeneer->product_category_id,
            'product_subcategory_id' => $woodVeneer->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'SCIF Wood Standard Door',
            'sci_standard' => 'ICD 705',
        ])
        ->assertSessionHasNoErrors();

    $wood = Product::query()->where('name', 'SCIF Wood Standard Door')->firstOrFail();

    expect($wood->sci_standard_id)->toBe($product->sci_standard_id);
    expect(ProductSciStandard::query()->count())->toBe(1);
});

test('a scif door stores one cam lift hinge that other scif doors can reuse', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Door Systems']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $hollowMetal = ProductSubcategory::query()->where('name', 'SCIF Compliant Hollow Metal Doors')->firstOrFail();
    $woodVeneer = ProductSubcategory::query()->where('name', 'SCIF Compliant Wood Veneer Doors')->firstOrFail();
    $other = ProductSubcategory::query()
        ->where('kind', 'door')
        ->whereRaw('LOWER(name) not in (?, ?)', [
            'scif compliant hollow metal doors',
            'scif compliant wood veneer doors',
        ])
        ->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $woodVeneer->product_category_id,
            'product_subcategory_id' => $woodVeneer->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'SCIF Wood Cam Lift Door',
            'cam_lift_hinge' => 'CL-100',
        ])
        ->assertSessionHasNoErrors();

    $wood = Product::query()->where('name', 'SCIF Wood Cam Lift Door')->firstOrFail();

    expect($wood->cam_lift_hinge)->toBe('CL-100');
    expect($wood->productCamLiftHinge?->name)->toBe('CL-100');
    expect(Schema::hasColumn('products', 'cam_lift_hinge'))->toBeFalse();
    expect(Schema::hasColumn('products', 'cam_lift_hinge_id'))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.products.edit', $wood))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.cam_lift_hinge', 'CL-100')
            ->where('options.camLiftHinges', ['CL-100'])
        );

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $hollowMetal->product_category_id,
            'product_subcategory_id' => $hollowMetal->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'SCIF Hollow Cam Lift Door',
            'cam_lift_hinge' => 'cl-100',
        ])
        ->assertSessionHasNoErrors();

    $hollow = Product::query()->where('name', 'SCIF Hollow Cam Lift Door')->firstOrFail();

    expect($hollow->cam_lift_hinge_id)->toBe($wood->cam_lift_hinge_id);
    expect(ProductCamLiftHinge::query()->count())->toBe(1);

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $other->product_category_id,
            'product_subcategory_id' => $other->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Plain Cam Lift Door',
            'cam_lift_hinge' => 'CL-100',
        ])
        ->assertSessionHasNoErrors();

    $plain = Product::query()->where('name', 'Plain Cam Lift Door')->firstOrFail();

    expect($plain->cam_lift_hinge)->toBeNull();
    expect(ProductCamLiftHinge::query()->count())->toBe(1);
});

test('a product records who created it, who updated it, and the operation', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Door Systems']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $subcategory = ProductSubcategory::query()->where('name', 'SCIF Compliant Hollow Metal Doors')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $subcategory->product_category_id,
            'product_subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Recorded SCIF Door',
        ])
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', 'Recorded SCIF Door')->firstOrFail();

    expect($product->created_by)->toBe($admin->id)
        ->and($product->updated_by)->toBe($admin->id)
        ->and($product->operations)->toHaveCount(1)
        ->and($product->operations->first()?->operation)->toBe('created')
        ->and($product->operations->first()?->user_id)->toBe($admin->id);

    $this->actingAs($admin)
        ->get(route('admin.products.show', $product))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.created_by_name', $admin->name)
            ->where('product.updated_by_name', $admin->name)
            ->where('product.created_on', $product->created_at->format('m/d/Y'))
            ->where('product.updated_on', $product->updated_at->format('m/d/Y'))
            ->where('product.operations.0.operation', 'created')
            ->where('product.operations.0.user_name', $admin->name)
            ->where('product.operations.0.happened_on', $product->created_at->format('m/d/Y'))
        );

    $this->actingAs($admin)
        ->patch(route('admin.products.update', $product), [
            'product_type_id' => $doorType->id,
            'product_category_id' => $subcategory->product_category_id,
            'product_subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Recorded SCIF Door',
            'abbreviation' => 'RSCIF',
        ])
        ->assertSessionHasNoErrors();

    $product->refresh();

    expect($product->abbreviation)->toBe('RSCIF')
        ->and($product->created_by)->toBe($admin->id)
        ->and($product->updated_by)->toBe($admin->id)
        ->and($product->operations()->orderBy('id')->pluck('operation')->all())->toBe(['created', 'updated']);
});

test('a category can be added from the product form', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.product-categories.store'), [
            'name' => 'Radiation Shielding',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.product-categories.store'), [
            'name' => 'radiation shielding',
        ])
        ->assertSessionHasNoErrors();

    $created = ProductCategory::query()
        ->whereRaw('LOWER(name) = ?', ['radiation shielding'])
        ->get();

    expect($created)->toHaveCount(1);
    expect($created->first()?->sort_order)->toBe(6);
});

test('a subcategory can be added under the selected category', function () {
    $admin = productAdmin();
    $bullet = ProductCategory::query()->where('name', 'Bullet & Forced Entry')->firstOrFail();
    $blast = ProductCategory::query()->where('name', 'Blast & Pressure')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.product-subcategories.store'), [
            'name' => 'Bullet Resistant Hollow Metal Doors',
            'product_category_id' => $bullet->id,
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.product-subcategories.store'), [
            'name' => 'bullet resistant hollow metal doors',
            'product_category_id' => $bullet->id,
        ])
        ->assertSessionHasNoErrors();

    $created = ProductSubcategory::query()
        ->where('product_category_id', $bullet->id)
        ->whereRaw('LOWER(name) = ?', ['bullet resistant hollow metal doors'])
        ->get();

    expect($created)->toHaveCount(1);
    expect($created->first()?->kind)->toBe('door');

    $this->actingAs($admin)
        ->post(route('admin.product-subcategories.store'), [
            'name' => 'Blast Windows',
            'product_category_id' => $blast->id,
        ])
        ->assertSessionHasNoErrors();

    expect(ProductSubcategory::query()->where('name', 'Blast Windows')->firstOrFail()->kind)->toBe('window');
    expect(ProductSubcategory::query()->where('name', 'Blast Windows')->firstOrFail()->product_category_id)->toBe($blast->id);
});

test('a door can be created with reusable parts', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Door Systems']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $hinge = Product::create([
        'name' => 'Heavy duty hinge',
        'kind' => Product::KIND_PART,
        'manufacturer_id' => $manufacturer->id,
    ]);

    $response = $this
        ->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'RF Door',
            'description' => 'Radio frequency door assembly',
            'notes' => '',
            'parts' => [
                ['part_id' => $hinge->id],
            ],
        ]);

    $door = Product::query()->where('name', 'RF Door')->with('parts')->firstOrFail();

    $response
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Product created successfully.')
        ->assertRedirect(route('admin.products.index', ['highlight' => $door->uuid]));

    expect($door->kind)->toBe(Product::KIND_DOOR);
    expect($door->product_type_id)->toBe($doorType->id);
    expect($door->manufacturer_id)->toBe($manufacturer->id);
    expect($door->parts)->toHaveCount(1);
    expect($door->parts->first()?->name)->toBe('Heavy duty hinge');
});

test('a window can be created after the door type with reusable parts', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Door Systems']);
    $windowType = ProductType::firstOrCreateForKind(Product::KIND_WINDOW);
    $glassType = WindowGlassType::query()->where('name', '1/2" LAM x 1/4" LAM')->firstOrFail();
    $glazingType = WindowGlazingType::query()->where('name', 'Neoprene')->firstOrFail();
    $seal = WindowSeal::query()->where('name', 'NC3')->firstOrFail();
    $glazing = Product::create([
        'name' => 'RF glazing',
        'kind' => Product::KIND_PART,
        'manufacturer_id' => $manufacturer->id,
    ]);

    $response = $this
        ->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $windowType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'RF Window',
            'description' => 'Radio frequency window assembly',
            'notes' => '',
            'stc_rating' => '46',
            'thickness' => '14"',
            'area_tested' => '18 SQ. FT.',
            'window_glazing_type_id' => $glazingType->id,
            'weight' => '30.1',
            'window_glass_type_id' => $glassType->id,
            'window_seal_id' => $seal->id,
            'parts' => [
                ['part_id' => $glazing->id],
            ],
        ]);

    $window = Product::query()->where('name', 'RF Window')->with('parts', 'productType', 'configurations', 'handings', 'glassType', 'glazingType', 'seal')->firstOrFail();

    $response
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Product created successfully.')
        ->assertRedirect(route('admin.products.index', ['highlight' => $window->uuid]));

    expect($windowType->kind())->toBe(Product::KIND_WINDOW);
    expect($windowType->allows_parts)->toBeTrue();
    expect($window->kind)->toBe(Product::KIND_WINDOW);
    expect($window->product_type_id)->toBe($windowType->id);
    expect($window->parts)->toHaveCount(1);
    expect($window->parts->first()?->name)->toBe('RF glazing');
    expect($window->stc_rating)->toBe('STC 46');
    expect($window->thickness)->toBe('14"');
    expect($window->area_tested)->toBe('18 SQ. FT.');
    expect($window->glazingType?->name)->toBe('Neoprene');
    expect((float) $window->weight)->toBe(30.1);
    expect($window->glassType?->name)->toBe('1/2" LAM x 1/4" LAM');
    expect($window->seal?->name)->toBe('NC3');
    expect($window->configurations)->toHaveCount(0);
    expect($window->handings)->toHaveCount(0);
});

test('a window stores many stc ratings, thicknesses, weights, and class types', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Window Systems']);
    $windowType = ProductType::firstOrCreateForKind(Product::KIND_WINDOW);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);

    $this->actingAs($admin)->post(route('admin.window-stc-ratings.store'), ['name' => '46'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.window-stc-ratings.store'), ['name' => '50'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.window-thicknesses.store'), ['name' => '2"'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.window-weights.store'), ['name' => '12 lb'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.window-weights.store'), ['name' => '18 lb'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.window-class-types.store'), ['name' => 'OTC'])->assertRedirect()->assertSessionHasNoErrors();

    $stc46 = ProductStcRating::query()->where('name', 'STC 46')->firstOrFail();
    $stc50 = ProductStcRating::query()->where('name', 'STC 50')->firstOrFail();
    $thickness = ProductThickness::query()->where('name', '2"')->firstOrFail();
    $light = ProductWeight::query()->where('name', '12 lb')->firstOrFail();
    $heavy = ProductWeight::query()->where('name', '18 lb')->firstOrFail();
    $classType = ProductClassType::query()->where('name', 'OTC')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $windowType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Catalog Window',
            'area_tested' => '18 SQ. FT.',
            'window_stc_ratings' => [
                ['stc_rating_id' => $stc46->id],
                ['stc_rating_id' => $stc50->id],
            ],
            'window_thicknesses' => [
                ['thickness_id' => $thickness->id],
            ],
            'window_weights' => [
                ['weight_id' => $light->id],
                ['weight_id' => $heavy->id],
            ],
            'window_class_types' => [
                ['class_type_id' => $classType->id],
            ],
            'configurations' => [],
        ])
        ->assertSessionHasNoErrors();

    $window = Product::query()->where('name', 'Catalog Window')->firstOrFail();

    expect($window->windowStcRatings->pluck('name')->all())->toEqualCanonicalizing(['STC 46', 'STC 50']);
    expect($window->windowThicknesses->pluck('name')->all())->toEqual(['2"']);
    expect($window->windowWeights->pluck('name')->all())->toEqualCanonicalizing(['12 lb', '18 lb']);
    expect($window->windowClassTypes->pluck('name')->all())->toEqual(['OTC']);
    expect($window->area_tested)->toBe('18 SQ. FT.');
    expect($window->stc_rating)->toBeNull();
    expect($window->weight)->toBeNull();
    expect($window->configurations)->toHaveCount(0);

    $this->actingAs($admin)
        ->get(route('admin.products.edit', $window))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.area_tested', '18 SQ. FT.')
            ->where('product.window_stc_ratings', function ($ratings) use ($stc46, $stc50): bool {
                $ids = collect($ratings)->pluck('id')->all();

                return in_array($stc46->id, $ids, true) && in_array($stc50->id, $ids, true);
            })
            ->where('options.windowClassTypes.0.name', 'OTC')
        );

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $windowType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Second Catalog Window',
            'window_stc_ratings' => [
                ['stc_rating_id' => $stc46->id],
            ],
        ])
        ->assertSessionHasNoErrors();

    expect(ProductStcRating::query()->where('name', 'STC 46')->count())->toBe(1);
    expect(Product::query()->where('name', 'Second Catalog Window')->firstOrFail()->windowStcRatings)->toHaveCount(1);

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Door Without Window Specs',
            'window_class_types' => [
                ['class_type_id' => $classType->id],
            ],
        ])
        ->assertSessionHasNoErrors();

    expect(Product::query()->where('name', 'Door Without Window Specs')->firstOrFail()->windowClassTypes)->toHaveCount(0);
});

test('a window configuration stores finishes and glass', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Gateway Window Finishes']);
    $windowType = ProductType::firstOrCreateForKind(Product::KIND_WINDOW);
    $prime = DoorFinish::query()->where('name', 'Prime Painted')->firstOrFail();
    $stainless = DoorFinish::query()->where('name', 'Stainless Steel')->firstOrFail();
    $historic = DoorFinish::query()->where('name', 'Historic Designs')->firstOrFail();
    $glass = WindowGlassType::query()->where('name', 'Glass Options')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $windowType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Finished Window',
            'finishes' => [
                ['finish_id' => $prime->id],
                ['finish_id' => $stainless->id],
                ['finish_id' => $historic->id],
            ],
            'window_glasses' => [
                ['glass_type_id' => $glass->id],
            ],
        ])
        ->assertSessionHasNoErrors();

    $window = Product::query()->where('name', 'Finished Window')->firstOrFail();

    expect($window->finishes->pluck('name')->all())->toEqualCanonicalizing([
        'Prime Painted',
        'Stainless Steel',
        'Historic Designs',
    ]);
    expect($window->windowGlasses->pluck('name')->all())->toEqual(['Glass Options']);
    expect($window->window_glass_type_id)->toBeNull();
});

test('a door can be saved with a different price per state', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Overly']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $newJersey = TaxState::query()->where('name', 'New Jersey')->firstOrFail();
    $newYork = TaxState::query()->where('name', 'New York')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'State Priced Door',
            'description' => 'Acoustic door',
            'notes' => '',
            'state_prices' => [
                [
                    'tax_state_id' => $newJersey->id,
                    'tax_rate' => '6.625',
                    'price' => '1250.50',
                    'markup_percent' => '25',
                    'min_markup_percent' => '15',
                ],
                [
                    'tax_state_id' => $newYork->id,
                    'tax_rate' => '4',
                    'price' => '1325.00',
                    'markup_percent' => '20',
                    'min_markup_percent' => '12',
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $door = Product::query()
        ->where('name', 'State Priced Door')
        ->with('statePrices.taxState')
        ->firstOrFail();

    expect(Schema::hasColumn('products', 'price'))->toBeFalse();
    expect(Schema::hasColumn('products', 'markup_percent'))->toBeFalse();
    expect(Schema::hasColumn('products', 'min_markup_percent'))->toBeFalse();
    expect(Schema::hasColumn('products', 'tax_state_id'))->toBeFalse();
    expect(Schema::hasColumn('products', 'tax_rate'))->toBeFalse();
    expect($door->statePrices)->toHaveCount(2);
    expect($door->statePrices->pluck('taxState.name')->all())->toEqualCanonicalizing(['New Jersey', 'New York']);
    expect((float) $door->statePrices->firstWhere('tax_state_id', $newJersey->id)?->price)->toBe(1250.5);
    expect((float) $door->statePrices->firstWhere('tax_state_id', $newJersey->id)?->tax_rate)->toBe(6.625);
    expect((float) $door->statePrices->firstWhere('tax_state_id', $newYork->id)?->price)->toBe(1325.0);
    expect((float) $door->statePrices->firstWhere('tax_state_id', $newYork->id)?->tax_rate)->toBe(4.0);
    expect((float) $newJersey->fresh()->rate)->toBe(6.625);
    expect((float) $newYork->fresh()->rate)->toBe(4.0);
});

test('a product sell price uses the matching project state', function () {
    $newJersey = TaxState::query()->where('name', 'New Jersey')->firstOrFail();
    $newYork = TaxState::query()->where('name', 'New York')->firstOrFail();
    $door = Product::create([
        'name' => 'State priced door',
        'kind' => Product::KIND_DOOR,
    ]);
    $door->statePrices()->create([
        'tax_state_id' => $newJersey->id,
        'price' => 1000,
        'markup_percent' => 25,
    ]);
    $door->statePrices()->create([
        'tax_state_id' => $newYork->id,
        'price' => 2000,
        'markup_percent' => 10,
    ]);

    expect($door->sellPriceForState('NJ'))->toBe(1250.0);
    expect($door->sellPriceForState('New Jersey'))->toBe(1250.0);
    expect($door->sellPriceForState('NY'))->toBe(2200.0);
    expect($door->sellPriceForState('PA'))->toBe(1250.0);
});

test('a door sell price falls back to a catalog state price', function () {
    $newJersey = TaxState::query()->where('name', 'New Jersey')->firstOrFail();
    $door = Product::create([
        'name' => 'State only door',
        'kind' => Product::KIND_DOOR,
    ]);
    $door->statePrices()->create([
        'tax_state_id' => $newJersey->id,
        'price' => 26980.90,
        'markup_percent' => 20,
    ]);

    expect($door->sellPriceForState(null))->toBe(32377.08);
    expect($door->sellPriceForState('PA'))->toBe(32377.08);
    expect($door->sellPriceForState('NJ'))->toBe(32377.08);
});

test('a part save ignores the old product price fields', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Curries']);
    $partType = ProductType::firstOrCreateForKind(Product::KIND_PART);
    $newJersey = TaxState::query()->where('name', 'New Jersey')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $partType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Closer',
            'description' => 'Closer',
            'notes' => '',
            'price' => '1250.50',
            'markup_percent' => '25',
            'min_markup_percent' => '15',
            'tax_state_id' => $newJersey->id,
            'tax_rate' => '6.625',
        ])
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', 'Closer')->firstOrFail();

    expect($product->statePrices)->toHaveCount(0);
    expect((float) $newJersey->fresh()->rate)->toBe(6.625);
});

test('a product tax percent can differ from the state default', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.tax-states.store'), [
            'name' => 'CT',
            'rate' => '6.35',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.tax-states.store'), [
            'name' => 'ct',
            'rate' => '6.35',
        ])
        ->assertSessionHasNoErrors();

    $connecticut = TaxState::query()->whereRaw('LOWER(name) = ?', ['ct'])->firstOrFail();

    expect(TaxState::query()->whereRaw('LOWER(name) = ?', ['ct'])->count())->toBe(1);
    expect((float) $connecticut->rate)->toBe(6.35);

    $manufacturer = Manufacturer::create(['name' => 'Curries']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'Threshold Door',
            'description' => 'Threshold',
            'notes' => '',
            'state_prices' => [
                [
                    'tax_state_id' => $connecticut->id,
                    'tax_rate' => '6.99',
                    'price' => '100',
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', 'Threshold Door')->firstOrFail();

    expect((float) $product->statePrices->first()?->tax_rate)->toBe(6.99);
    expect((float) $connecticut->fresh()->rate)->toBe(6.35);
});

test('another product type can be added beside door and window', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->from(route('admin.products.create'))
        ->post(route('admin.product-types.store'), [
            'name' => 'Hardware',
        ])
        ->assertSessionHasNoErrors();

    expect(ProductType::query()->whereRaw('LOWER(name) = ?', ['hardware'])->exists())->toBeTrue();

    $this->actingAs($admin)
        ->post(route('admin.product-types.store'), [
            'name' => 'window',
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Type already exists.');
});

test('manufacturers can be created and reused on products', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.manufacturers.store'), [
            'name' => 'Assa Abloy',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.manufacturers.store'), [
            'name' => 'assa abloy',
        ])
        ->assertSessionHasNoErrors();

    expect(Manufacturer::query()->whereRaw('LOWER(name) = ?', ['assa abloy'])->count())->toBe(1);
});

test('product models can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.product-models.store'), [
            'name' => 'KriegerShield 40 dB Hollow Metal Door',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.product-models.store'), [
            'name' => 'kriegershield 40 db hollow metal door',
        ])
        ->assertSessionHasNoErrors();

    expect(ProductModel::query()->whereRaw('LOWER(name) = ?', ['kriegershield 40 db hollow metal door'])->count())->toBe(1);
});

test('door parts are reusable across products', function () {
    $admin = productAdmin();
    $lockset = Product::create([
        'name' => 'Mortise lockset',
        'kind' => Product::KIND_PART,
    ]);
    $firstDoor = Product::create([
        'name' => 'First door',
        'kind' => Product::KIND_DOOR,
    ]);
    $secondDoor = Product::create([
        'name' => 'Second door',
        'kind' => Product::KIND_DOOR,
    ]);

    $firstDoor->parts()->attach($lockset->id);
    $secondDoor->parts()->attach($lockset->id);

    expect($lockset->fresh()->doors)->toHaveCount(2);

    $this->actingAs($admin)
        ->post(route('admin.products.catalog'), [
            'name' => 'mortise lockset',
            'kind' => Product::KIND_PART,
        ])
        ->assertSessionHasNoErrors();

    expect(Product::query()->whereRaw('LOWER(name) = ?', ['mortise lockset'])->count())->toBe(1);
});

test('a door can be created with construction ratings', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Overly']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $metal = DoorConstruction::query()->where('name', 'Metal')->firstOrFail();
    $wood = DoorConstruction::query()->firstOrCreate(['name' => 'Wood']);
    $single = DoorConfiguration::query()->where('name', 'Single')->firstOrFail();
    $double = DoorConfiguration::query()->where('name', 'Double')->firstOrFail();
    $slipIn = DoorFrame::query()->where('name', 'Slip-in with trim')->firstOrFail();
    $zAnchor = DoorFrame::query()->where('name', 'Z anchor')->firstOrFail();
    $thickPanel = DoorPanel::query()->where('name', '1¾″ thick panel')->firstOrFail();
    $doorBottom = DoorPanel::query()->where('name', 'Adjustable door bottom')->firstOrFail();
    $woodVeneer = DoorFinish::query()->where('name', 'Wood Veneer Available')->firstOrFail();
    $stainless = DoorFinish::query()->where('name', 'Stainless Steel')->firstOrFail();
    $standardHinge = DoorHinge::query()->where('name', 'Standard hinge, up to STC 45')->firstOrFail();
    $electrifiedHinge = DoorHinge::query()->where('name', 'Electrified hinge')->firstOrFail();
    $perimeterSeal = DoorSoundSeal::query()->where('name', 'NC3 perimeter seal')->firstOrFail();
    $bottomSeal = DoorSoundSeal::query()->where('name', 'NC2 door bottom seal')->firstOrFail();
    $visionLight = DoorVisionLight::query()->where('name', 'Vision lights')->firstOrFail();
    $transom = DoorVisionLight::query()->where('name', 'Transoms')->firstOrFail();
    $threshold = DoorThreshold::query()->where('name', '¼″ aluminum threshold')->firstOrFail();
    $leftHand = DoorHanding::query()->where('name', 'Left Hand')->firstOrFail();
    $rightHand = DoorHanding::query()->where('name', 'Right Hand')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => 'KriegerShield 40 dB Hollow Metal Door',
            'abbreviation' => 'RF-HM-40dB',
            'configurations' => [
                ['configuration_id' => $single->id],
                ['configuration_id' => $double->id],
            ],
            'frames' => [
                ['frame_id' => $slipIn->id],
                ['frame_id' => $zAnchor->id],
            ],
            'panels' => [
                ['panel_id' => $thickPanel->id],
                ['panel_id' => $doorBottom->id],
            ],
            'finishes' => [
                ['finish_id' => $woodVeneer->id],
                ['finish_id' => $stainless->id],
            ],
            'hinges' => [
                ['hinge_id' => $standardHinge->id],
                ['hinge_id' => $electrifiedHinge->id],
            ],
            'sound_seals' => [
                ['sound_seal_id' => $perimeterSeal->id],
                ['sound_seal_id' => $bottomSeal->id],
            ],
            'vision_lights' => [
                ['vision_light_id' => $visionLight->id],
                ['vision_light_id' => $transom->id],
            ],
            'thresholds' => [
                ['threshold_id' => $threshold->id],
            ],
            'handings' => [
                ['handing_id' => $leftHand->id],
                ['handing_id' => $rightHand->id],
            ],
            'description' => 'Acoustic door',
            'notes' => 'Shop notes',
            'rf_shielding' => '60 dB',
            'stc_rating' => '52',
            'ada' => '1',
            'fire_label' => '90 min',
            'thickness' => '1 3/4"',
            'constructions' => [
                ['construction_id' => $metal->id],
                ['construction_id' => $wood->id],
            ],
        ])
        ->assertSessionHasNoErrors();

    $door = Product::query()
        ->where('name', 'KriegerShield 40 dB Hollow Metal Door')
        ->with(['constructions', 'configurations', 'frames', 'panels', 'finishes', 'hinges', 'soundSeals', 'visionLights', 'thresholds', 'handings'])
        ->firstOrFail();

    expect($door->abbreviation)->toBe('RF-HM-40dB');
    expect($door->configurations->pluck('name')->all())->toEqualCanonicalizing(['Single', 'Double']);
    expect($door->frames->pluck('name')->all())->toEqualCanonicalizing(['Slip-in with trim', 'Z anchor']);
    expect($door->panels->pluck('name')->all())->toEqualCanonicalizing(['1¾″ thick panel', 'Adjustable door bottom']);
    expect($door->finishes->pluck('name')->all())->toEqualCanonicalizing(['Wood Veneer Available', 'Stainless Steel']);
    expect($door->hinges->pluck('name')->all())->toEqualCanonicalizing(['Standard hinge, up to STC 45', 'Electrified hinge']);
    expect($door->soundSeals->pluck('name')->all())->toEqualCanonicalizing(['NC3 perimeter seal', 'NC2 door bottom seal']);
    expect($door->visionLights->pluck('name')->all())->toEqualCanonicalizing(['Vision lights', 'Transoms']);
    expect($door->thresholds->pluck('name')->all())->toEqual(['¼″ aluminum threshold']);
    expect($door->handings->pluck('name')->all())->toEqualCanonicalizing(['Left Hand', 'Right Hand']);
    expect($door->rf_shielding)->toBe('60 dB');
    expect($door->kind_id)->toBe(ProductKind::idFor(Product::KIND_DOOR));
    expect($door->productKind?->name)->toBe(Product::KIND_DOOR);
    expect($door->productStcRating?->name)->toBe('STC 52');
    expect($door->productFireLabel?->name)->toBe('90 min');
    expect($door->productThickness?->name)->toBe('1 3/4"');
    expect(Schema::hasColumn('products', 'kind'))->toBeFalse();
    expect(Schema::hasColumn('products', 'stc_rating'))->toBeFalse();
    expect(Schema::hasColumn('products', 'fire_label'))->toBeFalse();
    expect(Schema::hasColumn('products', 'thickness'))->toBeFalse();
    expect($door->stc_rating)->toBe('STC 52');
    expect((bool) $door->ada)->toBeTrue();
    expect($door->fire_label)->toBe('90 min');
    expect($door->thickness)->toBe('1 3/4"');
    expect($door->constructions->pluck('name')->all())->toEqualCanonicalizing(['Metal', 'Wood']);
});

test('door constructions can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-constructions.store'), [
            'name' => 'Composite',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-constructions.store'), [
            'name' => 'composite',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorConstruction::query()->whereRaw('LOWER(name) = ?', ['composite'])->count())->toBe(1);
});

test('door configurations can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-configurations.store'), [
            'name' => 'Paired',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-configurations.store'), [
            'name' => 'paired',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorConfiguration::query()->whereRaw('LOWER(name) = ?', ['paired'])->count())->toBe(1);
});

test('door frames can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-frames.store'), [
            'name' => 'Punch and dimple',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-frames.store'), [
            'name' => 'punch and dimple',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorFrame::query()->whereRaw('LOWER(name) = ?', ['punch and dimple'])->count())->toBe(1);
});

test('door panels can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-panels.store'), [
            'name' => 'Seamless edge',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-panels.store'), [
            'name' => 'seamless edge',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorPanel::query()->whereRaw('LOWER(name) = ?', ['seamless edge'])->count())->toBe(1);
});

test('door finishes can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-finishes.store'), [
            'name' => 'Anodized Bronze',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-finishes.store'), [
            'name' => 'anodized bronze',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorFinish::query()->whereRaw('LOWER(name) = ?', ['anodized bronze'])->count())->toBe(1);
});

test('door hinges can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-hinges.store'), [
            'name' => 'Continuous hinge',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-hinges.store'), [
            'name' => 'continuous hinge',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorHinge::query()->whereRaw('LOWER(name) = ?', ['continuous hinge'])->count())->toBe(1);
});

test('door sound seals can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-sound-seals.store'), [
            'name' => 'Automatic door bottom',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-sound-seals.store'), [
            'name' => 'automatic door bottom',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorSoundSeal::query()->whereRaw('LOWER(name) = ?', ['automatic door bottom'])->count())->toBe(1);
});

test('door vision lights can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-vision-lights.store'), [
            'name' => 'Borrowed light',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-vision-lights.store'), [
            'name' => 'borrowed light',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorVisionLight::query()->whereRaw('LOWER(name) = ?', ['borrowed light'])->count())->toBe(1);
});

test('door thresholds can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-thresholds.store'), [
            'name' => 'Saddle threshold',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-thresholds.store'), [
            'name' => 'saddle threshold',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorThreshold::query()->whereRaw('LOWER(name) = ?', ['saddle threshold'])->count())->toBe(1);
});

test('door handings can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.door-handings.store'), [
            'name' => 'Center Pivot',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.door-handings.store'), [
            'name' => 'center pivot',
        ])
        ->assertSessionHasNoErrors();

    expect(DoorHanding::query()->whereRaw('LOWER(name) = ?', ['center pivot'])->count())->toBe(1);
});

test('window glass types can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.window-glass-types.store'), [
            'name' => '1" Insulated',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.window-glass-types.store'), [
            'name' => '1" insulated',
        ])
        ->assertSessionHasNoErrors();

    expect(WindowGlassType::query()->whereRaw('LOWER(name) = ?', ['1" insulated'])->count())->toBe(1);
});

test('window glazing types can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.window-glazing-types.store'), [
            'name' => 'Silicone',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.window-glazing-types.store'), [
            'name' => 'silicone',
        ])
        ->assertSessionHasNoErrors();

    expect(WindowGlazingType::query()->whereRaw('LOWER(name) = ?', ['silicone'])->count())->toBe(1);
});

test('window seals can be created and reused', function () {
    $admin = productAdmin();

    $this->actingAs($admin)
        ->post(route('admin.window-seals.store'), [
            'name' => 'EPDM',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.window-seals.store'), [
            'name' => 'epdm',
        ])
        ->assertSessionHasNoErrors();

    expect(WindowSeal::query()->whereRaw('LOWER(name) = ?', ['epdm'])->count())->toBe(1);
});

test('a model is unique for its category, subcategory, and manufacturer', function () {
    $admin = productAdmin();
    $overly = Manufacturer::create(['name' => 'Overly']);
    $curries = Manufacturer::create(['name' => 'Curries']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $category = ProductCategory::create(['name' => 'Doors']);
    $hollow = ProductSubcategory::create([
        'product_category_id' => $category->id,
        'name' => 'Acoustical Hollow Metal Doors',
        'kind' => 'door',
    ]);
    $veneer = ProductSubcategory::create([
        'product_category_id' => $category->id,
        'name' => 'Acoustical Wood Veneer Doors',
        'kind' => 'door',
    ]);
    $model = ProductModel::create(['name' => 'KriegerShield Shared']);

    Product::create([
        'name' => $model->name,
        'product_model_id' => $model->id,
        'kind' => Product::KIND_DOOR,
        'manufacturer_id' => $overly->id,
        'product_type_id' => $doorType->id,
        'product_category_id' => $category->id,
        'product_subcategory_id' => $hollow->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.products.model-availability', [
            'name' => 'kriegershield shared',
            'manufacturer_id' => $overly->id,
            'product_category_id' => $category->id,
            'product_subcategory_id' => $hollow->id,
        ]))
        ->assertOk()
        ->assertJson(['available' => false]);

    $this->actingAs($admin)
        ->get(route('admin.products.model-availability', [
            'name' => 'KriegerShield Shared',
            'manufacturer_id' => $overly->id,
            'product_category_id' => $category->id,
            'product_subcategory_id' => $veneer->id,
        ]))
        ->assertOk()
        ->assertJson(['available' => true]);

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $curries->id,
            'product_category_id' => $category->id,
            'product_subcategory_id' => $hollow->id,
            'name' => $model->name,
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $overly->id,
            'product_category_id' => $category->id,
            'product_subcategory_id' => $hollow->id,
            'name' => 'KriegerShield Shared',
        ])
        ->assertSessionHasErrors('name');

    expect(Product::query()->whereRaw('LOWER(name) = ?', ['kriegershield shared'])->count())->toBe(2);
});

test('a product model can only belong to one product', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Overly']);
    $doorType = ProductType::firstOrCreateForKind(Product::KIND_DOOR);
    $model = ProductModel::create(['name' => 'KriegerShield Exclusive']);

    Product::create([
        'name' => $model->name,
        'product_model_id' => $model->id,
        'kind' => Product::KIND_DOOR,
        'manufacturer_id' => $manufacturer->id,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $manufacturer->id,
            'product_model_id' => $model->id,
        ])
        ->assertSessionHasErrors('product_model_id');

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [
            'product_type_id' => $doorType->id,
            'manufacturer_id' => $manufacturer->id,
            'name' => $model->name,
        ])
        ->assertSessionHasErrors('name');
});

test('a product can be deleted', function () {
    $admin = productAdmin();
    $product = Product::create([
        'name' => 'Temp door',
        'kind' => Product::KIND_DOOR,
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.products.destroy', $product))
        ->assertRedirect(route('admin.products.index'))
        ->assertSessionHas('success', 'Product removed successfully.');

    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();

    $operation = ProductOperation::query()->where('product_name', 'Temp door')->first();

    expect($operation?->operation)->toBe('removed')
        ->and($operation?->user_id)->toBe($admin->id)
        ->and($operation?->product_id)->toBeNull();
});

test('the product list can be printed and exported as pdf or word', function () {
    $admin = productAdmin();
    $manufacturer = Manufacturer::create(['name' => 'Overly']);

    Product::create([
        'name' => 'RF Door Catalog Item',
        'kind' => Product::KIND_DOOR,
        'manufacturer_id' => $manufacturer->id,
    ]);
    Product::create([
        'name' => 'Hidden Closer',
        'kind' => Product::KIND_PART,
        'manufacturer_id' => $manufacturer->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.products.print', ['search' => 'RF Door']))
        ->assertOk()
        ->assertSee('Product catalog', false)
        ->assertSee('Gateway Door Systems', false)
        ->assertDontSee('Gateway operations', false)
        ->assertSee('Configuration', false)
        ->assertSee('Door handing', false)
        ->assertSee('Windows', false)
        ->assertSee('RF Door Catalog Item', false)
        ->assertDontSee('Hidden Closer', false);

    $pdf = $this->actingAs($admin)
        ->get(route('admin.products.export.pdf', ['search' => 'RF Door']));

    $pdf->assertOk();
    $pdf->assertHeader('content-disposition');
    expect((string) $pdf->headers->get('content-type'))->toStartWith('application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF');

    $word = $this->actingAs($admin)
        ->get(route('admin.products.export.word'));

    $word->assertOk();
    expect((string) $word->headers->get('content-type'))->toContain('wordprocessingml.document');
    expect((string) $word->headers->get('content-disposition'))->toContain('product-catalog-'.now()->year.'.docx');
});

test('a product document stores relations as lists and dates as month day year', function () {
    $product = Product::create([
        'name' => 'Secure door',
        'kind' => Product::KIND_DOOR,
    ]);
    $configuration = DoorConfiguration::create(['name' => 'Secure single leaf']);
    $product->configurations()->sync([$configuration->id]);
    $product->forceFill([
        'created_at' => '2026-12-01 15:15:00',
        'updated_at' => '2026-12-01 15:16:00',
    ])->save();
    $product->load('configurations');

    $document = ProductSecureStore::document($product);

    expect($document['name'])->toBe('Secure door');
    expect($document['kind'])->toBe(Product::KIND_DOOR);
    expect($document['created_on'])->toBe('12/01/2026');
    expect($document['updated_on'])->toBe('12/01/2026');
    expect($document['configurations'])->toBe([
        ['id' => $configuration->id, 'name' => 'Secure single leaf'],
    ]);
    expect($document['frames'])->toBe([]);
    expect($document['parts'])->toBe([]);
    expect($document['operations'])->toBe([]);
});

test('stc ratings keep the STC label and the number, and thicknesses use plain fractions', function () {
    $product = Product::create([
        'name' => 'Clean specs',
        'kind' => Product::KIND_DOOR,
        'stc_rating' => 'stc-49 extra',
        'thickness' => '1 ¾"',
    ]);

    expect($product->stc_rating)->toBe('STC 49');
    expect($product->thickness)->toBe('1 3/4"');
    expect($product->productStcRating?->name)->toBe('STC 49');
    expect($product->productThickness?->name)->toBe('1 3/4"');
});

test('a photo can be added for a category, subcategory, and manufacturer', function () {
    Storage::fake('public');
    $admin = productAdmin();
    $category = ProductCategory::create(['name' => 'Doors']);
    $subcategory = ProductSubcategory::create([
        'product_category_id' => $category->id,
        'name' => 'Acoustical Hollow Metal Doors',
        'kind' => 'door',
    ]);
    $manufacturer = Manufacturer::create(['name' => 'Krieger Photo']);

    $this->actingAs($admin)
        ->post(route('admin.products.catalog-image.store'), [
            'product_category_id' => $category->id,
            'product_subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'image' => UploadedFile::fake()->image('door.jpg', 1200, 800),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $image = ProductCatalogImage::query()->first();
    expect($image)->not->toBeNull();
    expect($image->product_category_id)->toBe($category->id);
    expect($image->path)->toEndWith('.webp');
    expect($image->preview_path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($image->path);
    Storage::disk('public')->assertExists($image->preview_path);
    $size = getimagesize(Storage::disk('public')->path($image->path));
    $previewSize = getimagesize(Storage::disk('public')->path($image->preview_path));
    expect($size[0])->toBeLessThanOrEqual(640);
    expect($size[1])->toBeLessThanOrEqual(384);
    expect($size['mime'])->toBe('image/webp');
    expect($previewSize[0])->toBeGreaterThan($size[0]);
    expect($previewSize['mime'])->toBe('image/webp');

    $this->actingAs($admin)
        ->post(route('admin.products.catalog-image.store'), [
            'product_category_id' => $category->id,
            'product_subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'image' => UploadedFile::fake()->image('replacement.png', 200, 200),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(ProductCatalogImage::query()->count())->toBe(1);
    $replacement = ProductCatalogImage::query()->first();
    expect($replacement->path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($replacement->path);
    Storage::disk('public')->assertExists($replacement->preview_path);
    Storage::disk('public')->assertMissing($image->path);
    Storage::disk('public')->assertMissing($image->preview_path);

    $this->actingAs($admin)
        ->get(route('admin.products.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('options.catalogImages', function ($images) use ($category, $subcategory, $manufacturer, $replacement): bool {
                return count($images) === 1
                    && $images[0]['product_category_id'] === $category->id
                    && $images[0]['product_subcategory_id'] === $subcategory->id
                    && $images[0]['manufacturer_id'] === $manufacturer->id
                    && str_contains($images[0]['url'], $replacement->path);
            })
        );
});
