<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\PendingMediaUpload;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

function catalogIdentityActor(PermissionsEnum $permission): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    return $user;
}

/** @return array<string, mixed> */
function catalogIdentityPayload(): array
{
    return [
        'name' => 'Unique catalog product',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
        'categories_ids' => [Category::factory()->create()->id],
        'status' => 'active',
    ];
}

/** @param array<string, mixed> $payload */
function catalogIdentityProduct(array $payload): Product
{
    $product = Product::factory()->create([
        'name' => $payload['name'],
        'brand_id' => $payload['brand_id'],
        'measurement_unit_id' => $payload['measurement_unit_id'],
    ]);
    $product->categories()->sync($payload['categories_ids']);

    return $product;
}

it('rejects invalid product registration fields without partial creation', function (string $field, mixed $invalid, string $error) {
    $payload = catalogIdentityPayload();
    $payload[$field] = $invalid;

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasErrors($error);

    expect(Product::query()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0);
})->with([
    'blank name' => ['name', '   ', 'name'],
    'missing brand' => ['brand_id', null, 'brand_id'],
    'unknown brand' => ['brand_id', 999999, 'brand_id'],
    'missing unit' => ['measurement_unit_id', null, 'measurement_unit_id'],
    'unknown unit' => ['measurement_unit_id', 999999, 'measurement_unit_id'],
    'no categories' => ['categories_ids', [], 'categories_ids'],
    'unknown category' => ['categories_ids', [999999], 'categories_ids.0'],
]);

it('rejects registration when the name is omitted', function () {
    $payload = catalogIdentityPayload();
    unset($payload['name']);
    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasErrors('name');
    expect(Product::query()->count())->toBe(0)->and(ProductVariant::query()->count())->toBe(0);
});

it('rejects clearing required fields on a complete product without changing associations', function (string $field, mixed $invalid, string $error) {
    $payload = catalogIdentityPayload();
    $product = catalogIdentityProduct($payload);
    $originalCategory = $payload['categories_ids'][0];
    $originalBrand = $payload['brand_id'];
    $originalUnit = $payload['measurement_unit_id'];
    $payload[$field] = $invalid;
    $payload['description'] = 'must not persist';

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('products.update', $product), $payload)
        ->assertSessionHasErrors($error);

    $product->refresh();
    expect($product->name)->toBe('Unique catalog product')
        ->and($product->brand_id)->toBe($originalBrand)
        ->and($product->measurement_unit_id)->toBe($originalUnit)
        ->and($product->description)->not->toBe('must not persist')
        ->and($product->categories()->pluck('categories.id')->all())->toBe([$originalCategory]);
})->with([
    'name' => ['name', '', 'name'],
    'brand' => ['brand_id', null, 'brand_id'],
    'unit' => ['measurement_unit_id', null, 'measurement_unit_id'],
    'categories' => ['categories_ids', [], 'categories_ids'],
]);

it('creates a complete product without optional commercial codes', function () {
    $payload = catalogIdentityPayload();
    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect($product->categories()->count())->toBe(1)
        ->and($product->variants()->count())->toBe(1)
        ->and($product->variants()->firstOrFail()->identifier)->toBeNull()
        ->and($product->variants()->firstOrFail()->barcode)->toBeNull();
});

it('rejects normalized product identity collisions including recoverably deleted products', function (string $name, bool $deleted) {
    $payload = catalogIdentityPayload();
    $payload['name'] = 'Jarabe pediátrico';
    $existing = catalogIdentityProduct($payload);
    if ($deleted) {
        $existing->delete();
    }
    $payload['name'] = $name;

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasErrors('name');

    expect(Product::withTrashed()->count())->toBe(1)
        ->and($existing->refresh()->name)->toBe('Jarabe pediátrico')
        ->and(ProductVariant::query()->count())->toBe(0);
})->with([
    'case' => ['JARABE PEDIÁTRICO', false],
    'accent' => ['Jarabe pediatrico', false],
    'decomposed accent' => ["Jarabe pedia\u{0301}trico", false],
    'internal whitespace' => ['Jarabe  pediátrico', false],
    'outer whitespace' => ['  Jarabe pediátrico  ', false],
    'deleted combination' => [' JARABE  PEDIATRICO ', true],
]);

it('allows a name under another brand and preserves its display spelling', function () {
    $payload = catalogIdentityPayload();
    $payload['name'] = 'Ibuprofeno 800mg';
    catalogIdentityProduct($payload);
    $payload['brand_id'] = Brand::factory()->create()->id;
    $payload['name'] = 'IBUPROFENO 800mg';

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    expect(Product::query()->where('brand_id', $payload['brand_id'])->firstOrFail()->name)->toBe('IBUPROFENO 800mg');
});

it('allows a same-row normalized label correction and preserves the chosen spelling', function () {
    $payload = catalogIdentityPayload();
    $payload['name'] = 'Jarabe pediátrico';
    $product = catalogIdentityProduct($payload);
    $payload['name'] = 'JARABE pediatrico';

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('products.update', $product), $payload)
        ->assertSessionHasNoErrors();

    expect($product->refresh()->name)->toBe('JARABE pediatrico')
        ->and(Product::query()->count())->toBe(1);
});

it('rejects product rename or brand changes that collide without partial category updates', function (string $mode) {
    $payload = catalogIdentityPayload();
    $reserved = catalogIdentityProduct($payload);
    $candidatePayload = $payload;
    $candidatePayload['name'] = $mode === 'name' ? 'Different product' : $payload['name'];
    if ($mode === 'brand') {
        $candidatePayload['brand_id'] = Brand::factory()->create()->id;
    }
    $candidate = catalogIdentityProduct($candidatePayload);
    $originalBrand = $candidatePayload['brand_id'];
    $originalCategory = $candidatePayload['categories_ids'][0];
    $candidatePayload['name'] = $payload['name'];
    $candidatePayload['brand_id'] = $payload['brand_id'];
    $candidatePayload['categories_ids'] = [Category::factory()->create()->id];

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('products.update', $candidate), $candidatePayload)
        ->assertSessionHasErrors('name');

    $errors = implode(' ', session('errors')->getBag('default')->all());
    expect($candidate->refresh()->name)->toBe($mode === 'name' ? 'Different product' : $payload['name'])
        ->and($candidate->refresh()->brand_id)->toBe($originalBrand)
        ->and($candidate->categories()->pluck('categories.id')->all())->toBe([$originalCategory])
        ->and($errors)->not->toContain($reserved->description);
})->with(['rename' => 'name', 'brand' => 'brand']);

it('does not disclose identity conflicts to callers without catalog permission', function () {
    $payload = catalogIdentityPayload();
    $reserved = catalogIdentityProduct($payload);
    $payload['description'] = 'unauthorized write';

    actingAs(User::factory()->create())
        ->postJson(route('products.store'), $payload)
        ->assertForbidden()
        ->assertJsonMissingValidationErrors();

    expect(Product::query()->count())->toBe(1)
        ->and($reserved->refresh()->description)->not->toBe('unauthorized write')
        ->and(ProductVariant::query()->count())->toBe(0);
});

it('rejects an unauthorized colliding product edit without changing its category', function () {
    $payload = catalogIdentityPayload();
    catalogIdentityProduct($payload);
    $candidatePayload = $payload;
    $candidatePayload['name'] = 'Separate product';
    $candidate = catalogIdentityProduct($candidatePayload);
    $categoryId = $payload['categories_ids'][0];
    $candidatePayload['name'] = $payload['name'];
    $candidatePayload['categories_ids'] = [Category::factory()->create()->id];

    actingAs(User::factory()->create())
        ->putJson(route('products.update', $candidate), $candidatePayload)
        ->assertForbidden()
        ->assertJsonMissingValidationErrors();

    expect($candidate->refresh()->name)->toBe('Separate product')
        ->and($candidate->categories()->pluck('categories.id')->all())->toBe([$categoryId]);
});

it('rejects code conflicts in selected variants without saving a partial product', function (string $field, bool $existing) {
    $payload = catalogIdentityPayload();
    if ($existing) {
        ProductVariant::factory()->for(Product::factory())->create([$field => 'CONFLICT-CODE', 'status' => 'archived']);
    }
    $payload['has_variants'] = true;
    $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
    $payload['variants'] = [
        ['option_values' => ['Size' => 'S'], $field => $existing ? 'OTHER-CODE' : 'CONFLICT-CODE'],
        ['option_values' => ['Size' => 'M'], $field => 'CONFLICT-CODE'],
    ];
    $originalVariantCount = ProductVariant::query()->count();

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasErrors("variants.1.{$field}");

    expect(Product::query()->where('name', $payload['name'])->exists())->toBeFalse()
        ->and(ProductVariant::query()->count())->toBe($originalVariantCount)
        ->and(ProductOption::query()->count())->toBe(0)
        ->and(ProductOptionValue::query()->count())->toBe(0);
})->with([
    'in-batch identifier' => ['identifier', false],
    'in-batch barcode' => ['barcode', false],
    'saved identifier' => ['identifier', true],
    'saved barcode' => ['barcode', true],
]);

it('rejects case-only duplicate codes in selected variant rows atomically', function (string $field) {
    $payload = catalogIdentityPayload();
    $payload['has_variants'] = true;
    $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
    $payload['variants'] = [
        ['option_values' => ['Size' => 'S'], $field => 'ABC123'],
        ['option_values' => ['Size' => 'M'], $field => 'abc123'],
    ];

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasErrors("variants.1.{$field}");

    expect(Product::query()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0)
        ->and(ProductOption::query()->count())->toBe(0)
        ->and(ProductOptionValue::query()->count())->toBe(0);
    $this->assertDatabaseCount('category_product', 0);
    $this->assertDatabaseCount('product_variant_option_values', 0);
})->with(['identifier', 'barcode']);

it('rejects case-only archived code conflicts in default and selected creation', function (string $field, bool $selected) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([
        $field => 'ABC123',
        'status' => 'archived',
    ]);
    $payload = catalogIdentityPayload();
    if ($selected) {
        $payload['has_variants'] = true;
        $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
        $payload['variants'] = [
            ['option_values' => ['Size' => 'S']],
            ['option_values' => ['Size' => 'M'], $field => 'abc123'],
        ];
    } else {
        $payload[$field] = 'abc123';
    }

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasErrors($selected ? "variants.1.{$field}" : $field);

    expect(Product::query()->where('name', $payload['name'])->exists())->toBeFalse()
        ->and(ProductVariant::query()->count())->toBe(1)
        ->and(ProductOption::query()->count())->toBe(0)
        ->and(ProductOptionValue::query()->count())->toBe(0)
        ->and($reserved->refresh()->{$field})->toBe('ABC123')
        ->and($reserved->status)->toBe('archived');
    $this->assertDatabaseCount('category_product', 0);
    $this->assertDatabaseCount('product_variant_option_values', 0);
})->with([
    'default identifier' => ['identifier', false],
    'default barcode' => ['barcode', false],
    'selected identifier' => ['identifier', true],
    'selected barcode' => ['barcode', true],
]);

it('permits case-only matches across different code fields', function (string $field, string $otherField) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([
        $field => null,
        $otherField => 'ABC123',
        'status' => 'archived',
    ]);
    $payload = catalogIdentityPayload();
    $payload[$field] = 'abc123';

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $variant = Product::query()->where('name', $payload['name'])->firstOrFail()->variants()->firstOrFail();
    expect($variant->{$field})->toBe('abc123')
        ->and($reserved->refresh()->{$otherField})->toBe('ABC123');
})->with([
    'identifier against barcode' => ['identifier', 'barcode'],
    'barcode against identifier' => ['barcode', 'identifier'],
]);

it('keeps non-case code differences distinct and preserves submitted values', function (string $field, string $reservedCode, string $newCode) {
    $otherField = $field === 'identifier' ? 'barcode' : 'identifier';
    $reserved = ProductVariant::factory()->for(Product::factory())->create([
        $field => $reservedCode,
        $otherField => null,
        'status' => 'archived',
    ]);
    $payload = catalogIdentityPayload();
    $payload[$field] = $newCode;

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $variant = Product::query()->where('name', $payload['name'])->firstOrFail()->variants()->firstOrFail();
    expect($variant->{$field})->toBe($newCode)
        ->and($reserved->refresh()->{$field})->toBe($reservedCode);
})->with([
    'identifier diacritic' => ['identifier', 'ABÉ123', 'ABE123'],
    'barcode diacritic' => ['barcode', 'ABÉ123', 'ABE123'],
    'identifier internal space' => ['identifier', 'AB 123', 'AB123'],
    'barcode internal space' => ['barcode', 'AB 123', 'AB123'],
    'identifier leading zero' => ['identifier', '00123', '123'],
    'barcode leading zero' => ['barcode', '00123', '123'],
]);

it('rejects a default variant code reserved by a variant of a deleted product', function (string $field) {
    $other = Product::factory()->create();
    $reserved = ProductVariant::factory()->for($other)->create([$field => 'RESERVED-CODE', 'status' => 'archived']);
    $other->delete();
    $payload = catalogIdentityPayload();
    $payload[$field] = 'RESERVED-CODE';

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasErrors($field);

    expect(Product::query()->where('name', $payload['name'])->exists())->toBeFalse()
        ->and($reserved->refresh()->{$field})->toBe('RESERVED-CODE')
        ->and(ProductVariant::query()->count())->toBe(1);
})->with(['identifier', 'barcode']);

it('preserves pending media when a default barcode is rejected', function () {
    Storage::fake('public');
    config(['media-library.disk_name' => 'public']);
    $actor = catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE);
    $upload = actingAs($actor)->postJson(route('products.media.store'), [
        'file' => UploadedFile::fake()->image('catalog.jpg'),
    ])->assertCreated();
    $pending = PendingMediaUpload::query()->whereKey((int) $upload->json('id'))->firstOrFail();
    $media = $pending->getFirstMedia('temp');
    expect($media)->not->toBeNull();
    if ($media === null) {
        throw new RuntimeException('Pending upload has no media.');
    }
    $path = $media->getPathRelativeToRoot();
    Storage::disk('public')->assertExists($path);
    ProductVariant::factory()->for(Product::factory())->create(['barcode' => 'RESERVED-BARCODE', 'status' => 'archived']);
    $payload = catalogIdentityPayload();
    $payload['barcode'] = 'RESERVED-BARCODE';
    $payload['pending_media_ids'] = [$pending->id];

    actingAs($actor)->post(route('products.store'), $payload)->assertSessionHasErrors('barcode');

    expect(Product::query()->where('name', $payload['name'])->exists())->toBeFalse()
        ->and(PendingMediaUpload::query()->whereKey($pending->id)->exists())->toBeTrue()
        ->and($pending->refresh()->getFirstMedia('temp')?->id)->toBe($media->id);
    Storage::disk('public')->assertExists($path);
});

it('treats identifiers and barcodes as separate namespaces', function (string $field, string $otherField) {
    ProductVariant::factory()->for(Product::factory())->create([
        $otherField => 'CROSS-FIELD-CODE',
        $field => null,
    ]);
    $payload = catalogIdentityPayload();
    $payload[$field] = 'CROSS-FIELD-CODE';

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $variant = Product::query()->where('name', $payload['name'])->firstOrFail()->variants()->firstOrFail();
    expect($variant->{$field})->toBe('CROSS-FIELD-CODE');
})->with([
    'identifier can match barcode' => ['identifier', 'barcode'],
    'barcode can match identifier' => ['barcode', 'identifier'],
]);

it('allows selected variants without codes', function () {
    $payload = catalogIdentityPayload();
    $payload['has_variants'] = true;
    $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
    $payload['variants'] = [
        ['option_values' => ['Size' => 'S']],
        ['option_values' => ['Size' => 'M']],
    ];

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $variants = Product::query()->where('name', $payload['name'])->firstOrFail()->variants;
    expect($variants)->toHaveCount(2);
    foreach ($variants as $variant) {
        expect($variant->identifier)->toBeNull()->and($variant->barcode)->toBeNull()
            ->and($variant->values()->count())->toBe(1);
    }
});

it('rejects a manual identifier held by an archived variant on another product', function () {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([
        'identifier' => 'ARCHIVED-IDENTIFIER', 'status' => 'archived',
    ]);
    $product = catalogIdentityProduct(catalogIdentityPayload());
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id]);

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('variant.store', $product), [
            'identifier' => 'ARCHIVED-IDENTIFIER',
            'option_value_ids' => [$value->id],
        ])->assertSessionHasErrors('identifier');

    expect($reserved->refresh()->identifier)->toBe('ARCHIVED-IDENTIFIER')
        ->and($product->variants()->count())->toBe(0);
    $this->assertDatabaseMissing('product_variant_option_values', ['product_option_value_id' => $value->id]);
});

it('manually creates distinct option combinations without codes', function () {
    $product = catalogIdentityProduct(catalogIdentityPayload());
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    $first = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'S']);
    $second = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'M']);
    $actor = catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE);
    foreach ([$first, $second] as $value) {
        actingAs($actor)->post(route('variant.store', $product), ['option_value_ids' => [$value->id]])
            ->assertSessionHasNoErrors();
    }
    $variants = $product->variants()->get();
    expect($variants)->toHaveCount(2);
    foreach ($variants as $variant) {
        expect($variant->identifier)->toBeNull()->and($variant->barcode)->toBeNull()
            ->and($variant->values()->count())->toBe(1);
    }
});

it('does not replicate variant codes with pricing or inventory policy', function () {
    $product = catalogIdentityProduct(catalogIdentityPayload());
    $source = ProductVariant::factory()->for($product)->create(['identifier' => 'SOURCE-SKU', 'barcode' => 'SOURCE-BARCODE']);
    $sibling = ProductVariant::factory()->for($product)->create(['identifier' => 'SIBLING-SKU', 'barcode' => 'SIBLING-BARCODE']);

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('inventory.variant.update', $source), [
            'identifier' => 'UPDATED-SKU', 'barcode' => 'UPDATED-BARCODE',
            'price' => 20, 'margin_type' => 'percent', 'margin_value' => 10,
            'minimum_stock_level' => 5, 'has_expiration' => true, 'status' => 'active',
            'replicate_pricing' => true, 'replicate_inventory_policy' => true,
        ])->assertSessionHasNoErrors();

    expect($source->refresh()->identifier)->toBe('UPDATED-SKU')
        ->and($source->refresh()->barcode)->toBe('UPDATED-BARCODE')
        ->and($sibling->refresh()->identifier)->toBe('SIBLING-SKU')
        ->and($sibling->refresh()->barcode)->toBe('SIBLING-BARCODE')
        ->and((float) $sibling->refresh()->price)->toBe(20.0)
        ->and($sibling->refresh()->minimum_stock_level)->toBe(5);
});

it('generates uncoded variants while retaining the default variant codes', function () {
    $payload = catalogIdentityPayload();
    $product = catalogIdentityProduct($payload);
    $default = ProductVariant::factory()->for($product)->create([
        'identifier' => 'DEFAULT-SKU',
        'barcode' => 'DEFAULT-BARCODE',
    ]);

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('variant.generate', $product), ['options' => [['name' => 'Size', 'values' => ['S', 'M']]]])
        ->assertSessionHasNoErrors();

    expect($product->variants()->count())->toBe(2)
        ->and($default->refresh()->identifier)->toBe('DEFAULT-SKU')
        ->and($default->refresh()->barcode)->toBe('DEFAULT-BARCODE')
        ->and($default->values()->count())->toBe(1);
    $sibling = $product->variants()->whereKeyNot($default->id)->firstOrFail();
    expect($sibling->identifier)->toBeNull()->and($sibling->barcode)->toBeNull()
        ->and($sibling->values()->count())->toBe(1);
});

it('retains its own variant codes when updating the overview', function () {
    $variant = ProductVariant::factory()->for(Product::factory())->create([
        'identifier' => 'OWN-SKU', 'barcode' => 'OWN-BARCODE',
    ]);

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('inventory.variant.update', $variant), [
            'section' => 'overview', 'identifier' => 'OWN-SKU', 'barcode' => 'OWN-BARCODE',
            'status' => 'active', 'has_expiration' => false,
        ])->assertSessionHasNoErrors();

    expect($variant->refresh()->identifier)->toBe('OWN-SKU')
        ->and($variant->refresh()->barcode)->toBe('OWN-BARCODE');
});

it('rejects an overview code held by an archived variant without changing the edited variant', function (string $field) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([
        $field => 'ARCHIVED-CODE', 'status' => 'archived',
    ]);
    $variant = ProductVariant::factory()->for(Product::factory())->create([$field => 'ORIGINAL-CODE']);

    actingAs(catalogIdentityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('inventory.variant.update', $variant), [
            'section' => 'overview', 'identifier' => $variant->identifier, 'barcode' => $variant->barcode,
            $field => $reserved->{$field},
            'status' => 'active', 'has_expiration' => false,
        ])->assertSessionHasErrors($field);

    expect($variant->refresh()->{$field})->toBe('ORIGINAL-CODE')
        ->and($reserved->refresh()->{$field})->toBe('ARCHIVED-CODE')
        ->and($reserved->refresh()->status)->toBe('archived');
})->with(['identifier', 'barcode']);
