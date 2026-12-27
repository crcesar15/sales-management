<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('keeps every mixed POS proof on the authorized Admin route for an Admin-only viewer', function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Storage::fake('local');
    $store = Store::factory()->create(['status' => 'active']);
    $cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS);
    $cashier->stores()->attach($store);
    CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')
        ->for($cashier, 'cashier')->create(['status' => CashRegisterShiftStatus::OPEN]);
    $variant = ProductVariant::factory()->for(Product::factory()->state(['status' => 'active']))->create(['status' => 'active']);
    Batch::factory()->for($store)->for($variant, 'productVariant')->create([
        'expiry_date' => now()->addMonth(), 'status' => 'active',
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0,
    ]);
    $this->actingAs($cashier)->post(route('pos.sales.store'), [
        'intent' => 'payment', 'is_walk_in' => true, 'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '90.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $sale = SalesOrder::query()->sole();
    $token = $this->postJson(route('api.v1.pos.sales.handover-preview', $sale))->assertOk()->json('data.token');
    $cash = UploadedFile::fake()->image('cash.png', 2, 2);
    $qr = UploadedFile::fake()->image('qr.png', 3, 2);
    $this->post(route('pos.sales.complete', $sale), [
        'handover_token' => $token, 'payment_mode' => 'split', 'cash_amount' => '30.00',
        'qr_amount' => '60.00', 'qr_confirmed' => true, 'cash_proof' => $cash, 'qr_proof' => $qr,
    ])->assertRedirect(route('pos.sales.completed'))->assertSessionHasNoErrors();

    $viewer = User::factory()->create()->givePermissionTo([Grant::SALES_VIEW, Grant::SALES_VIEW_ALL]);
    $viewer->stores()->attach($store);
    expect($viewer->can(Grant::POS_ACCESS->value))->toBeFalse();
    $urls = $sale->receipts()->orderBy('id')->get()->map(fn ($receipt) => route('sales-orders.receipts.proof', [$sale, $receipt]))->all();
    expect($urls)->toHaveCount(2);

    $this->actingAs($viewer)->get(route('sales-orders.show', $sale))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('order.receipts', 2)
        ->where('order.receipts.0.proof_url', $urls[0])
        ->where('order.receipts.1.proof_url', $urls[1]));
    foreach ([$cash, $qr] as $index => $upload) {
        $download = $this->get($urls[$index])->assertOk()->assertDownload($upload->getClientOriginalName());
        expect($download->streamedContent())->toBe($upload->get());
    }
});
