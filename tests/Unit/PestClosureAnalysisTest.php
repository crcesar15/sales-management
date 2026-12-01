<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

it('checks typed Pest properties in unsaved editor buffers', function (string $original, string $property, string $propertyType): void {
    $root = dirname(__DIR__, 2);
    $file = tempnam(sys_get_temp_dir(), 'pest-phpstan-');

    if ($file === false) {
        throw new RuntimeException('Could not create the PHPStan fixture.');
    }

    $source = sprintf(<<<'PHP'
        <?php
        /**
         * @pest-property \App\Models\Store $store
         * @pest-property \%s $%s
         */
        it('probe', function (): void {
            \PHPStan\dumpType($this->store);
            \PHPStan\dumpType($this->%s);
            $this->travelTo(now());
            $this->nonexistentProperty;
            $this->unassignedProperty = new \stdClass();
            $this->store = new \stdClass();
        });
        PHP, $propertyType, $property, $property);

    try {
        file_put_contents($file, $source);

        $process = new Process([
            PHP_BINARY,
            $root . '/vendor/bin/phpstan',
            'analyse',
            '-c',
            $root . '/phpstan.neon.dist',
            '--no-progress',
            '--error-format=json',
            '--tmp-file=' . $file,
            '--instead-of=' . $root . '/' . $original,
            $root . '/' . $original,
        ], $root, [
            'APP_ENV' => 'testing',
            'APP_CONFIG_CACHE' => $file . '.config',
            'DATABASE_URL' => '',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ], null, 120);
        $process->run();

        expect($process->getExitCode())->toBe(1);
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $messages = array_column($result['files'][$root . '/' . $original]['messages'], 'message');

        $output = implode("\n", $messages);
        expect($output)
            ->toContain('Dumped type: App\\Models\\Store')
            ->toContain('Dumped type: ' . $propertyType)
            ->toContain('::$nonexistentProperty.')
            ->toContain('::$unassignedProperty.')
            ->toContain('::$store (App\\Models\\Store) does not accept stdClass.');
        expect(str_contains($output, '::travelTo()'))->toBeFalse();
    } finally {
        unlink($file);
    }
})->with([
    ['tests/Feature/Batches/BatchModelTest.php', 'variant', App\Models\ProductVariant::class],
    ['tests/Feature/Batches/BatchModelTest.php', 'receptionOrder', App\Models\ReceptionOrder::class],
    ['tests/Feature/Dashboard/DashboardTest.php', 'admin', App\Models\User::class],
    ['tests/Feature/Inventory/StockAdjustmentTest.php', 'variant', App\Models\ProductVariant::class],
    ['tests/Feature/Inventory/StockAdjustmentTest.php', 'admin', App\Models\User::class],
]);
