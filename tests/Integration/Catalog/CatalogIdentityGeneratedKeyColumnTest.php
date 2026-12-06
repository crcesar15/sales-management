<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\MigrationsStarted;

test('activation rejects a stored generated identifier key before migration', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    if ($db->table('products')->count() !== 0 || $db->table('product_variants')->count() !== 0) {
        throw new RuntimeException('CAT-01 generated key fixture requires an empty catalog.');
    }

    cat01ActivationFixture($app, function (Connection $fixture): void {
        $fixture->statement('ALTER TABLE product_variants DROP COLUMN identifier_key, ADD COLUMN identifier_key VARBINARY(200) GENERATED ALWAYS AS (NULL) STORED');
    });

    $columnQuery = "SELECT COLUMN_TYPE, IS_NULLABLE, EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_variants' AND COLUMN_NAME = 'identifier_key'";
    $columns = $db->select($columnQuery);
    expect($columns)->toHaveCount(1)
        ->and(mb_strtolower($columns[0]->COLUMN_TYPE))->toBe('varbinary(200)')
        ->and($columns[0]->IS_NULLABLE)->toBe('YES')
        ->and(mb_strtoupper($columns[0]->EXTRA))->toContain('STORED GENERATED')
        ->and($columns[0]->GENERATION_EXPRESSION)->not->toBe('');

    $before = cat01ActivationSnapshot($db);
    $started = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$started): void {
        $started = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);

    expect($exit)->not->toBe(0)
        ->and($started)->toBeFalse()
        ->and(cat01ActivationSnapshot($db))->toEqual($before)
        ->and($db->select($columnQuery))->toEqual($columns);
});
