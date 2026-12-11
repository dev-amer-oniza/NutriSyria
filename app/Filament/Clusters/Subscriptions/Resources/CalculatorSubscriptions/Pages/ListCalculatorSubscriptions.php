<?php

namespace App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions\Pages;

use App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions\CalculatorSubscriptionResource;
use App\Services\Calculator\CalculatorSubscriptions;
use Filament\Resources\Pages\ListRecords;

class ListCalculatorSubscriptions extends ListRecords
{
    protected static string $resource = CalculatorSubscriptionResource::class;

    public function mount(): void
    {
        parent::mount();
        // Receipts answered more than a year ago lose their file (the owner's decision 5a), here rather than on a scheduler.
        app(CalculatorSubscriptions::class)->pruneReceipts();
    }
}
