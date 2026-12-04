<?php

declare(strict_types=1);

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    // Flush any leftover settings cache entries from previous tests.
    Cache::flush();
});

it('reads stored values, casts and defaults despite stale legacy entries', function () {
    Setting::factory()->create(['key' => 'tax_rate', 'value' => '13', 'group' => 'sales']);
    Setting::factory()->create(['key' => 'expiry_alert_days', 'value' => '30', 'group' => 'sales']);
    Cache::forever('settings.tax_rate', '99');
    Cache::forever('settings.missing_setting', 'stale');

    expect(Setting::get('tax_rate'))->toBe(13.0)
        ->and(Setting::get('expiry_alert_days'))->toBe(30)
        ->and(Setting::get('missing_setting', 'fallback'))->toBe('fallback')
        ->and(Cache::get('settings.tax_rate'))->toBe('99')
        ->and(Cache::get('settings.missing_setting'))->toBe('stale');
});

it('reads the updated key from the database without evicting its old entry', function () {
    Setting::factory()->create(['key' => 'tax_rate', 'value' => '13', 'group' => 'sales']);
    Cache::forever('settings.tax_rate', '99');
    Setting::set('tax_rate', 20);

    expect(Setting::get('tax_rate'))->toBe(20.0)
        ->and(Cache::get('settings.tax_rate'))->toBe('99');
});

it('reads updated and unrelated group values without evicting the old group entry', function () {
    Setting::factory()->create(['key' => 'tax_rate', 'value' => '13', 'group' => 'sales']);
    Setting::factory()->create(['key' => 'currency_code', 'value' => 'BOB', 'group' => 'sales']);
    $stale = ['tax_rate' => '99', 'currency_code' => 'stale'];
    Cache::forever('settings.group.sales', $stale);
    Setting::set('tax_rate', 20);

    expect(Setting::group('sales'))->toBe(['tax_rate' => '20', 'currency_code' => 'BOB'])
        ->and(Cache::get('settings.group.sales'))->toBe($stale);
});

it('does not depend on a cache driver for settings model reads or writes', function () {
    foreach (['get', 'group', 'set'] as $method) {
        $reflection = new ReflectionMethod(Setting::class, $method);
        $filename = $reflection->getFileName();
        if ($filename === false || ($lines = file($filename)) === false) {
            throw new RuntimeException('Unable to read settings method source.');
        }
        $source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
        expect($source)->not->toContain('Cache::')
            ->not->toContain('cache(')
            ->not->toContain('SettingsCacheInvalidator');
    }
});
