<?php

namespace App\Providers;

use App\Contracts\MidtransGateway;
use App\Models\Faq;
use App\Services\MidtransSnapGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MidtransGateway::class, MidtransSnapGateway::class);
    }

    public function boot(): void
    {
        View::composer('partials.help', function ($view): void {
            $locale = app()->getLocale();
            $view->with('helpFaqs', Cache::remember(
                'faqs_help_'.$locale,
                now()->addHour(),
                fn () => Faq::active()->get(),
            ));
        });
    }
}
