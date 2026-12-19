<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Spatie\Permission\PermissionRegistrar;

final class RequestPermissionRegistrar extends PermissionRegistrar
{
    private ?CacheRepository $sharedCache = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function withRequestCache(Closure $callback): mixed
    {
        if ($this->sharedCache !== null) {
            return $callback();
        }

        $this->sharedCache = $this->cache;
        $this->cache = new Repository(new ArrayStore);
        $this->clearPermissionsCollection();

        try {
            return $callback();
        } finally {
            $this->clearPermissionsCollection();
            $this->cache = $this->sharedCache;
            $this->sharedCache = null;
        }
    }

    public function forgetCachedPermissions(): bool
    {
        $local = parent::forgetCachedPermissions();

        if ($this->sharedCache !== null) {
            return $this->sharedCache->forget($this->cacheKey);
        }

        return $local;
    }
}
