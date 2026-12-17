<?php

namespace App\Observers;

use App\Models\Series;
use App\Services\HomeCarouselService;
use Illuminate\Support\Facades\Cache;

class SeriesObserver
{
    public function created(Series $series): void
    {
        $this->forgetSeriesCaches();
    }

    public function updated(Series $series): void
    {
        $this->forgetSeriesCaches();
    }

    public function deleted(Series $series): void
    {
        $this->forgetSeriesCaches();
    }

    /**
     * Bust the cached homepage carousels: the series strips live in
     * HomeCarouselService's blob. (The per-strip keys cleared here before
     * 2026-12-17 had not been read since that blob replaced them.)
     */
    private function forgetSeriesCaches(): void
    {
        Cache::forget(HomeCarouselService::CACHE_KEY);
    }
}
