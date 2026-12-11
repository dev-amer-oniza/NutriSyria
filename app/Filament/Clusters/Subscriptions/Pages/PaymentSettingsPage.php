<?php

namespace App\Filament\Clusters\Subscriptions\Pages;

use App\Filament\Clusters\Subscriptions\SubscriptionsCluster;
use App\Filament\Support\ImageUpload;
use App\Services\Calculator\PaymentSettings;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * "طريقة الدفع": the Sham Cash QR and account ID on the subscription page (the owner's decision 4a:
 * changed here if the account changes). Until both are set, the site does not ask anyone to pay.
 */
class PaymentSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.clusters.subscriptions.pages.payment-settings';

    protected static ?string $cluster = SubscriptionsCluster::class;

    protected static ?string $slug = 'payment';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|\BackedEnum|null $activeNavigationIcon = Heroicon::QrCode;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'طريقة الدفع';

    protected static ?string $title = 'طريقة الدفع';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(PaymentSettings $settings): void
    {
        $payment = $settings->get();
        $this->getForm('form')->fill(['qr' => $payment->qrPath, 'account' => $payment->account]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('حساب شام كاش')
                    ->components([
                        ImageUpload::apply(FileUpload::make('qr'))
                            ->label('صورة الـQR')
                            ->disk('public')
                            ->directory('payment')
                            ->required(),
                        TextInput::make('account')
                            ->label('رقم الحساب (ID)')
                            ->required()
                            ->maxLength(120)
                            ->regex('/^[A-Za-z0-9\-_]+$/')
                            ->validationMessages(['regex' => 'الرقم بيكون حروف إنكليزية وأرقام بس، بلا مسافات.']),
                    ]),
            ]);
    }

    public function save(PaymentSettings $settings): void
    {
        $state = $this->getForm('form')->getState();
        $settings->save($state['qr'] ?: null, $state['account'] ?? null);

        Notification::make()->title('انحفظت طريقة الدفع، وظهرت بصفحة الاشتراك.')->success()->send();
    }
}
