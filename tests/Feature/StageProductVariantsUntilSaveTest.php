<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Batch;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

/** @return array<string, array<mixed>> */
function stagedVariantSnapshot(): array
{
    $snapshot = [];
    foreach (['products', 'category_product', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values'] as $table) {
        $rows = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        usort($rows, fn ($a, $b) => strcmp(json_encode($a, JSON_THROW_ON_ERROR), json_encode($b, JSON_THROW_ON_ERROR)));
        $snapshot[$table] = $rows;
    }

    return $snapshot;
}

/** @return array{Product, ProductOptionValue, ProductOptionValue, ProductOptionValue, ProductOptionValue, ProductVariant} */
function stagedVariantFixture(): array
{
    $product = Product::factory()->create([
        'description' => 'Original description',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
    ]);
    $product->categories()->attach(Category::factory()->create());
    $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $size = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Size']);
    $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
    $blue = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Azul']);
    $small = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'S']);
    $medium = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'M']);
    $existing = ProductVariant::factory()->for($product)->create();
    $existing->values()->attach([$red->id, $small->id]);

    return [$product, $red, $blue, $small, $medium, $existing];
}

function stagedVariantActor(bool $inventory = false): User
{
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    if ($inventory) {
        $actor->givePermissionTo(PermissionsEnum::INVENTORY_VIEW);
    }

    return $actor;
}

it('saves exactly the selected variants and product fields without changing saved siblings', function (bool $inventory) {
    [$product, $red, $blue, $small, $medium, $existing] = stagedVariantFixture();
    $actor = stagedVariantActor($inventory);
    $replacement = Category::factory()->create();
    $beforeVariant = DB::table('product_variants')->where('id', $existing->id)->first();
    $beforeValues = $existing->values()->orderBy('product_option_values.id')->pluck('product_option_values.id')->all();

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'description' => 'Edited description',
            'categories_ids' => [$replacement->id],
            'pending_variants' => [
                ['option_value_ids' => [$red->id, $medium->id]],
                ['option_value_ids' => [$blue->id, $small->id]],
            ],
        ])->assertRedirect(route('products.edit', $product))->assertSessionHasNoErrors();

    expect($product->refresh()->description)->toBe('Edited description')
        ->and($product->categories()->pluck('categories.id')->all())->toBe([$replacement->id])
        ->and(DB::table('product_variants')->where('id', $existing->id)->first())->toEqual($beforeVariant)
        ->and($existing->values()->orderBy('product_option_values.id')->pluck('product_option_values.id')->all())->toBe($beforeValues);
    $created = $product->variants()->whereKeyNot($existing->id)->orderBy('id')->get();
    expect($created)->toHaveCount(2);
    $combinations = [];
    foreach ($created as $variant) {
        expect($variant->identifier)->toBeNull()
            ->and($variant->barcode)->toBeNull()
            ->and((float) $variant->price)->toBe(0.0)
            ->and($variant->status)->toBe('active');
        $ids = $variant->values()->orderBy('product_option_values.id')->pluck('product_option_values.id')->all();
        $combinations[] = implode(',', $ids);
    }
    $expected = [[$red->id, $medium->id], [$blue->id, $small->id]];
    $expected = array_map(function ($ids) {
        sort($ids);

        return implode(',', $ids);
    }, $expected);
    sort($expected);
    sort($combinations);
    expect($combinations)->toBe($expected);
})->with(['catalog only' => [false], 'inventory view' => [true]]);

it('preserves legacy partial updates when the batch is absent or empty', function (bool $include) {
    [$product] = stagedVariantFixture();
    $actor = stagedVariantActor();
    $before = stagedVariantSnapshot();
    $payload = ['description' => 'Legacy description'];
    if ($include) {
        $payload['pending_variants'] = [];
    }

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), $payload)
        ->assertRedirect(route('products.edit', $product))->assertSessionHasNoErrors();

    $after = stagedVariantSnapshot();
    expect($product->refresh()->description)->toBe('Legacy description');
    foreach (['category_product', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values'] as $table) {
        expect($after[$table])->toBe($before[$table]);
    }
})->with(['omitted' => [false], 'empty' => [true]]);

it('rejects a malformed pending batch without changing the product', function () {
    [$product] = stagedVariantFixture();
    $actor = stagedVariantActor();
    $before = stagedVariantSnapshot();

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'description' => 'Must not persist',
            'pending_variants' => 'not a list',
        ])->assertRedirect(route('products.edit', $product))->assertSessionHasErrors('pending_variants');

    expect(stagedVariantSnapshot())->toBe($before);
});

it('retains the independent manual route and its inventory destination', function () {
    [$product, $red, , , $medium, $existing] = stagedVariantFixture();
    $actor = stagedVariantActor(true);

    $response = actingAs($actor)->post(route('variant.store', $product), [
        'option_value_ids' => [$red->id, $medium->id],
    ]);

    $created = $product->variants()->whereKeyNot($existing->id)->sole();
    $response->assertRedirect(route('inventory.variants.show', $created))->assertSessionHasNoErrors();
    expect($created->identifier)->toBeNull()
        ->and($created->barcode)->toBeNull()
        ->and((float) $created->price)->toBe(0.0)
        ->and($created->status)->toBe('active')
        ->and($created->values()->orderBy('product_option_values.id')->pluck('product_option_values.id')->all())->toBe([$red->id, $medium->id]);
});

it('rejects the complete save for invalid or conflicting selections', function (string $case, string $error) {
    [$product, $red, $blue, $small, $medium, $existing] = stagedVariantFixture();
    $actor = stagedVariantActor();
    $valid = ['option_value_ids' => [$red->id, $medium->id]];
    $invalid = ['option_value_ids' => [$blue->id, $small->id]];
    if ($case === 'archived') {
        $existing->update(['status' => 'archived']);
        $invalid = ['option_value_ids' => [$small->id, $red->id]];
    } elseif ($case === 'duplicate tuple') {
        $invalid = ['option_value_ids' => [$medium->id, $red->id]];
    } elseif ($case === 'incomplete') {
        $invalid = ['option_value_ids' => [$blue->id]];
    } elseif ($case === 'duplicate value') {
        $invalid = ['option_value_ids' => [$blue->id, $blue->id]];
    } elseif ($case === 'foreign') {
        $other = Product::factory()->create();
        $otherOption = ProductOption::factory()->create(['product_id' => $other->id]);
        $foreign = ProductOptionValue::factory()->create(['product_option_id' => $otherOption->id]);
        $invalid = ['option_value_ids' => [$foreign->id, $small->id]];
    } elseif ($case === 'deleted') {
        $id = $blue->id;
        $blue->delete();
        $invalid = ['option_value_ids' => [$id, $small->id]];
    } elseif ($case === 'extraneous') {
        $invalid['price'] = 17;
    } elseif ($case === 'missing ids') {
        $invalid = [];
    }
    $category = Category::factory()->create();
    $before = stagedVariantSnapshot();

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'description' => 'Must not persist',
            'categories_ids' => [$category->id],
            'pending_variants' => [$valid, $invalid],
        ])->assertRedirect(route('products.edit', $product))->assertSessionHasErrors($error);

    expect(stagedVariantSnapshot())->toBe($before);
})->with([
    'archived reversed identity' => ['archived', 'pending_variants.1.option_value_ids'],
    'duplicate reversed tuple' => ['duplicate tuple', 'pending_variants.1.option_value_ids'],
    'incomplete' => ['incomplete', 'pending_variants.1.option_value_ids'],
    'duplicate id' => ['duplicate value', 'pending_variants.1.option_value_ids.1'],
    'foreign value' => ['foreign', 'pending_variants.1.option_value_ids'],
    'deleted value' => ['deleted', 'pending_variants.1.option_value_ids.0'],
    'unknown entry field' => ['extraneous', 'pending_variants.1'],
    'missing list' => ['missing ids', 'pending_variants.1.option_value_ids'],
]);

it('rejects invalid product fields without saving a valid selection', function () {
    [$product, $red, , , $medium] = stagedVariantFixture();
    $actor = stagedVariantActor();
    $before = stagedVariantSnapshot();

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'name' => '',
            'description' => 'Must not persist',
            'pending_variants' => [['option_value_ids' => [$red->id, $medium->id]]],
        ])->assertRedirect(route('products.edit', $product))->assertSessionHasErrors('name');
    expect(stagedVariantSnapshot())->toBe($before);
});

it('preserves the existing unconfigured default when saving a selected combination', function () {
    [$product, $red, , , $medium, $configured] = stagedVariantFixture();
    $default = ProductVariant::factory()->for($product)->create();
    $original = DB::table('product_variants')->where('id', $default->id)->first();
    $actor = stagedVariantActor();

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'description' => 'Edited description',
            'pending_variants' => [['option_value_ids' => [$red->id, $medium->id]]],
        ])->assertRedirect(route('products.edit', $product))->assertSessionHasNoErrors();

    expect($product->refresh()->description)->toBe('Edited description')
        ->and(DB::table('product_variants')->where('id', $default->id)->first())->toEqual($original)
        ->and($default->values()->count())->toBe(0)
        ->and($configured->values()->count())->toBe(2)
        ->and($product->variants()->count())->toBe(3);
    $created = $product->variants()->whereNotIn('id', [$configured->id, $default->id])->sole();
    expect($created->values()->orderBy('product_option_values.id')->pluck('product_option_values.id')->all())
        ->toBe([$red->id, $medium->id]);
});

it('rejects stale dimensions added through the option writer before saving', function () {
    [$product, $red, , , $medium, $configured] = stagedVariantFixture();
    $configured->delete();
    $actor = stagedVariantActor();
    actingAs($actor)->post(route('option.store', $product), ['name' => 'Material', 'values' => ['Cotton']])
        ->assertRedirect(route('products.edit', $product))->assertSessionHasNoErrors();
    $before = stagedVariantSnapshot();

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'description' => 'Must not persist',
            'pending_variants' => [['option_value_ids' => [$red->id, $medium->id]]],
        ])->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('pending_variants.0.option_value_ids');
    expect(stagedVariantSnapshot())->toBe($before);
});

it('rejects a protected historical field and the pending variant together', function (string $field) {
    [$product, $red, , , $medium, $existing] = stagedVariantFixture();
    $batch = Batch::factory()->create([
        'product_variant_id' => $existing->id,
        'initial_quantity' => 10,
        'remaining_quantity' => 10,
        'missing_quantity' => 0,
        'sold_quantity' => 0,
        'transferred_quantity' => 0,
        'status' => 'active',
    ]);
    $replacement = $field === 'brand_id' ? Brand::factory()->create()->id : MeasurementUnit::factory()->create()->id;
    $actor = stagedVariantActor();
    $before = stagedVariantSnapshot();
    $beforeBatch = DB::table('batches')->where('id', $batch->id)->first();

    actingAs($actor)->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            $field => $replacement,
            'description' => 'Must not persist',
            'pending_variants' => [['option_value_ids' => [$red->id, $medium->id]]],
        ])->assertRedirect(route('products.edit', $product))->assertSessionHasErrors($field);

    expect(stagedVariantSnapshot())->toBe($before)
        ->and(DB::table('batches')->where('id', $batch->id)->first())->toEqual($beforeBatch);
})->with(['brand_id', 'measurement_unit_id']);

it('denies a save when edit permission was revoked after the draft was opened', function () {
    [$product, $red, , , $medium] = stagedVariantFixture();
    $actor = stagedVariantActor();
    actingAs($actor)->get(route('products.edit', $product))->assertOk();
    $actor->revokePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = stagedVariantSnapshot();

    actingAs($actor)->putJson(route('products.update', $product), [
        'description' => 'Must not persist',
        'pending_variants' => [['option_value_ids' => [$red->id, $medium->id]]],
    ])->assertForbidden();
    expect(stagedVariantSnapshot())->toBe($before);
});

it('preserves both pending and existing physical media when a combination conflicts', function () {
    Storage::fake('public');
    config(['media-library.disk_name' => 'public']);
    [$product, $red, $blue, $small, $medium] = stagedVariantFixture();
    $actor = stagedVariantActor();
    $existingMedia = $product->addMedia(UploadedFile::fake()->image('existing.jpg'))->toMediaCollection('images');
    $upload = actingAs($actor)->withHeader('Accept', 'application/json')
        ->post(route('products.media.store'), ['file' => UploadedFile::fake()->image('pending.jpg')])
        ->assertCreated();
    $pendingId = $upload->json('id');
    expect($pendingId)->toBeInt();
    if (! is_int($pendingId)) {
        throw new RuntimeException('Pending upload response did not contain an integer ID.');
    }
    $pending = PendingMediaUpload::query()->whereKey($pendingId)->firstOrFail();
    $pendingMedia = $pending->getFirstMedia('temp');
    if ($pendingMedia === null) {
        throw new RuntimeException('Pending upload has no physical media record.');
    }
    $existingPath = $existingMedia->getPathRelativeToRoot();
    $pendingPath = $pendingMedia->getPathRelativeToRoot();
    Storage::disk('public')->assertExists($existingPath);
    Storage::disk('public')->assertExists($pendingPath);
    $before = stagedVariantSnapshot();

    actingAs($actor)->withHeader('Accept', 'text/html')->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'description' => 'Must not persist',
            'pending_media_ids' => [$pending->id],
            'remove_media_ids' => [$existingMedia->id],
            'pending_variants' => [
                ['option_value_ids' => [$blue->id, $small->id]],
                ['option_value_ids' => [$red->id, $small->id]],
            ],
        ])->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('pending_variants.1.option_value_ids');

    $freshProduct = $product->fresh();
    $freshPending = $pending->fresh();
    if ($freshProduct === null || $freshPending === null) {
        throw new RuntimeException('Product or pending upload disappeared after rejected save.');
    }
    $freshPendingMedia = $freshPending->getFirstMedia('temp');
    if ($freshPendingMedia === null) {
        throw new RuntimeException('Pending media disappeared after rejected save.');
    }
    expect(stagedVariantSnapshot())->toBe($before)
        ->and(PendingMediaUpload::query()->whereKey($pending->id)->exists())->toBeTrue()
        ->and($freshProduct->getMedia('images')->pluck('id')->all())->toContain($existingMedia->id)
        ->and($freshPendingMedia->id)->toBe($pendingMedia->id);
    Storage::disk('public')->assertExists($existingPath);
    Storage::disk('public')->assertExists($pendingPath);
});
