<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Vendor;

use function Pest\Laravel\actingAs;

it('allows another option on an already optioned product with an unconfigured default and supplier offer', function () {
    $product = Product::factory()->create();
    $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
    $variant = ProductVariant::factory()->for($product)->create();
    $offer = Catalog::factory()->create([
        'vendor_id' => Vendor::factory()->create()->id,
        'product_variant_id' => $variant->id,
        'unit_id' => null,
        'price' => 10,
        'status' => 'active',
    ]);
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $originalProduct = $product->refresh()->getRawOriginal();
    $originalOption = $color->refresh()->getRawOriginal();
    $originalValue = $red->refresh()->getRawOriginal();
    $originalVariant = $variant->refresh()->getRawOriginal();
    $originalOffer = $offer->refresh()->getRawOriginal();

    actingAs($actor)->post(route('option.store', $product), [
        'name' => 'Talla', 'values' => ['S', 'M'],
    ])->assertRedirect(route('products.edit', $product))->assertSessionHasNoErrors();

    $size = $product->options()->where('name', 'Talla')->sole();
    expect($product->options()->count())->toBe(2)
        ->and($size->values()->orderBy('value')->pluck('value')->all())->toBe(['M', 'S'])
        ->and($product->refresh()->getRawOriginal())->toBe($originalProduct)
        ->and($color->refresh()->getRawOriginal())->toBe($originalOption)
        ->and($red->refresh()->getRawOriginal())->toBe($originalValue)
        ->and($color->values()->count())->toBe(1)
        ->and($product->variants()->count())->toBe(1)
        ->and($variant->refresh()->getRawOriginal())->toBe($originalVariant)
        ->and($variant->values()->count())->toBe(0)
        ->and($offer->refresh()->getRawOriginal())->toBe($originalOffer);
});
