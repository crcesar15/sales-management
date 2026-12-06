<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CatalogIdentityActivationService;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

final class ActivateCatalogIdentityCommand extends Command
{
    protected $signature = 'catalog:activate-identity {--read-connection=}';

    protected $description = 'Run the supervised disposable catalog identity activation';

    public function handle(CatalogIdentityActivationService $activation): int
    {
        try {
            $reader = $this->option('read-connection');
            if (! is_string($reader) || $reader === '') {
                throw new InvalidArgumentException('Invalid reader.');
            }
            [$success, $result] = $activation->activate($reader);
            foreach ($result as $label => $count) {
                $this->line($label . '=' . $count);
            }

            return $success ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('writer_fence_unverified');

            return self::FAILURE;
        }
    }
}
