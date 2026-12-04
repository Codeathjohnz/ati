<?php

namespace App\Providers;

use App\Models\TrainingProgram;
use App\Observers\TrainingProgramObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        TrainingProgram::observe(TrainingProgramObserver::class);
    }
}
