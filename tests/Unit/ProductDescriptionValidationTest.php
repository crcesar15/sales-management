<?php

declare(strict_types=1);

use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;

it('accepts long product descriptions', function (StoreProductRequest|UpdateProductRequest $request) {
    $factory = new Factory(new Translator(new ArrayLoader, 'en'));
    $description = str_repeat('Descripción extensa. ', 100);
    $validator = $factory->make(
        ['description' => $description],
        ['description' => $request->rules()['description']],
    );

    expect($validator->passes())->toBeTrue()
        ->and($validator->validated())->toBe(['description' => $description]);
})->with([[fn () => new StoreProductRequest], [fn () => new UpdateProductRequest]]);

it('preserves nullable string validation for product descriptions', function (StoreProductRequest|UpdateProductRequest $request) {
    $factory = new Factory(new Translator(new ArrayLoader, 'en'));
    $rules = ['description' => $request->rules()['description']];

    foreach ([[], ['description' => null], ['description' => 'Short description']] as $data) {
        $validator = $factory->make($data, $rules);
        expect($validator->passes())->toBeTrue()
            ->and($validator->validated())->toBe($data);
    }

    $validator = $factory->make(['description' => ['invalid']], $rules);
    expect($validator->fails())->toBeTrue()
        ->and($validator->failed())->toBe(['description' => ['String' => []]]);
})->with([[fn () => new StoreProductRequest], [fn () => new UpdateProductRequest]]);
