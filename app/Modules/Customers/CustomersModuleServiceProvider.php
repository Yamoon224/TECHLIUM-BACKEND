<?php

declare(strict_types=1);

namespace App\Modules\Customers;

use App\Modules\Customers\Application\Listeners\DeleteProductReviews;
use App\Modules\Customers\Domain\TicketSla;
use App\Modules\Customers\Application\Dashboard\ReviewsSection;
use App\Modules\Customers\Application\Dashboard\SupportSection;
use App\Modules\Shared\Dashboard\DashboardSection;
use App\Modules\Shared\Events\ProductDeleted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class CustomersModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            TicketSla::class,
            fn () => new TicketSla((array) config('support.first_response_hours')),
        );

        $this->app->tag([SupportSection::class, ReviewsSection::class], DashboardSection::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');

        Event::listen(ProductDeleted::class, DeleteProductReviews::class);
    }
}
