<?php

namespace App\Traits;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

trait Throttles
{
    /**
     * Get the current throttle value
     *
     * @return mixed
     */
    protected function getThrottleValue($throttleName, $tag)
    {
        return Cache::tags("$throttleName.throttle")->get($tag);
    }

    /**
     * Increment the throttle value
     *
     * The count lives for two minutes from the first failure; later failures do not extend it. add() and increment()
     * are atomic in the cache store, so concurrent failures are all counted.
     */
    protected function incrementThrottleValue($throttleName, $tag)
    {
        $cache = Cache::tags("$throttleName.throttle");
        $window = Carbon::now()->addMinutes(2);

        $added = $cache->add($tag, 0, $window);
        $count = (int) $cache->increment($tag);

        // The count expired between add() and increment(), so increment() created it without an expiry.
        if (! $added && $count === 1) {
            $cache->put($tag, 1, $window);
        }
    }

    /**
     * Reset the throttle value
     */
    protected function resetThrottleValue($throttleName, $tag)
    {
        Cache::tags("$throttleName.throttle")->forget($tag);
    }
}
