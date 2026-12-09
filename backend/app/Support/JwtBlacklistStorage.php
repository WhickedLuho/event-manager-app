<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use PHPOpenSourceSaver\JWTAuth\Providers\Storage\Illuminate;

/**
 * Keeps the JWT blacklist in the dedicated 'jwt' cache store (Redis db 2),
 * separate from the application cache (D-44).
 */
class JwtBlacklistStorage extends Illuminate
{
    public function __construct(CacheFactory $cache)
    {
        parent::__construct($cache->store('jwt'));
    }
}
