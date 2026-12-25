<?php

namespace App\Filament\Clusters\Brands\Resources\Brands\Schemas;

use App\Auth\Access;
use App\Enums\BrandKind;
use App\Enums\SyrianGovernorate;
use App\Filament\Support\ImageUpload;
use App\Models\Brand;
use App\Services\Brands\BrandNutritionist;
use App\Services\Brands\ClientOwner;
use App\Services\Nutrition\ProductNotices;
use App\Support\ArabicCount;
use App\Support\Site\OpeningHours;
use App\Support\Site\RestaurantSlug;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // «العميل» is the admin's word: its owner reads about their own place.
                Section::make(fn (?Brand $record) => auth()->user()?->isSuperAdmin() || ! $record ? 'بيانات العميل' : 'معلومات '.($record->kind === BrandKind::Brand ? 'البراند' : 'المطعم'))
                    ->columns(2)
                    ->components([
                        // "إضافة عميل" starts from a signed-up account (the owner's decision): the
                        // pages hand it to ClientOwner, which also gives a plain account its role.
                        Select::make('owner_id')
                            ->label('صاحب الحساب')
                            ->helperText(fn (?Brand $record) => $record
                                ? 'المسؤول عن هذا العميل. إذا غيّرته، بينتقل له وبينفك الربط عن القديم.'
                                : 'اختار إيميل شخص مسجّل بالموقع. بيصير هو المسؤول، وبتنفتحله لوحة التحكم.')
                            // The newest accounts, with the rest a search away: anyone may sign up on the site.
                            ->options(fn (?Brand $record) => app(ClientOwner::class)->options(brand: $record))
                            ->getSearchResultsUsing(fn (string $search) => app(ClientOwner::class)->options($search))
                            ->getOptionLabelUsing(fn (mixed $value) => app(ClientOwner::class)->label((int) $value))
                            ->searchable()
                            // A new client needs one; an older one without an owner can be saved as it is.
                            ->required(fn (?Brand $record) => $record === null)
                            ->dehydrated(false)
                            ->visible(fn () => (bool) auth()->user()?->isSuperAdmin())
                            ->columnSpanFull(),
                        // Optional (the owner's decision): who approves its recipes. Handed to
                        // BrandNutritionist by the pages, which passes on what waits.
                        Select::make('nutritionist_id')
                            ->label('أخصائي التغذية (اختياري)')
                            ->placeholder('بلا أخصائي: بيعتمد المراجع')
                            ->options(fn (?Brand $record) => app(BrandNutritionist::class)->options($record))
                            ->searchable()
                            ->live()
                            ->helperText(fn (?Brand $record, mixed $state) => self::nutritionistHint($record, $state))
                            ->dehydrated(false)
                            ->visible(fn () => (bool) auth()->user()?->isSuperAdmin())
                            ->columnSpanFull(),
                        // Restaurant or brand: the admin's call (decision 1a), shown to the owner.
                        ToggleButtons::make('kind')
                            ->label('النوع')
                            ->options(BrandKind::class)
                            ->default(BrandKind::Restaurant->value)
                            ->inline()
                            ->required()
                            ->disabled(fn () => ! auth()->user()?->isSuperAdmin())
                            ->helperText(fn () => auth()->user()?->isSuperAdmin()
                                ? 'يظهر للناس بالموقع: «مطعم» أو «براند».'
                                : 'تحدّده إدارة NutriSyria. ويظهر للناس بالموقع.')
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->label('اسم المطعم أو البراند')
                            ->helperText('هذا ما يراه الناس بالموقع.')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        // The page's English address (the owner's decision a): the admin's call, as
                        // shared links rely on it; the QR code keeps /r/{id} whatever it is.
                        TextInput::make('slug')
                            ->label('اسم بالرابط (بالإنكليزي)')
                            ->visible(fn () => (bool) auth()->user()?->allows(Access::BRANDS_MANAGE_ALL))
                            ->prefix(fn () => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')).'/restaurants/')
                            ->placeholder('grala-homemade')
                            ->helperText('حروف إنكليزية صغيرة وأرقام وشرطة. إذا اسم المطعم بالإنكليزي وتركت الحقل فاضي، منعبّيه منه. رمز QR ما بيتغيّر لو غيّرته.')
                            ->extraAttributes(['dir' => 'ltr'])
                            ->maxLength(RestaurantSlug::MAX)
                            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? strtolower(trim($state)) : null)
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                                if (filled($value) && ! RestaurantSlug::valid(strtolower(trim((string) $value)))) {
                                    $fail('اكتب حروف إنكليزية صغيرة وأرقام، وبيناتها شرطة، متل grala-homemade (وما يكون أرقام بس).');
                                }
                            })
                            ->unique(Brand::class, 'slug', ignoreRecord: true)
                            ->validationMessages(['unique' => 'هالاسم مستعمل لعميل تاني.'])
                            ->columnSpanFull(),
                        TextInput::make('phone_1')
                            ->label('رقم الهاتف الأول')
                            ->tel()
                            ->maxLength(32),
                        TextInput::make('phone_2')
                            ->label('رقم الهاتف الثاني')
                            ->tel()
                            ->maxLength(32),
                        Toggle::make('has_delivery')
                            ->label('يقدّم توصيلاً')
                            ->default(false),
                        Toggle::make('is_active')
                            // Activating a brand is the admin's call: the owner does not see it at all
                            // (the owner's request). A hidden field is not sent, so it cannot change.
                            ->visible(fn () => (bool) auth()->user()?->allows(Access::BRANDS_MANAGE_ALL))
                            ->label('نشط')
                            ->default(true)
                            ->helperText('غير النشط لا يظهر للناس بالموقع'),
                        Textarea::make('description')
                            ->label('الوصف')
                            ->columnSpanFull(),
                    ]),
                // Shown on the restaurant's page on the site; empty fields are not shown.
                Section::make('التواصل والموقع')
                    ->description('تظهر في صفحة المطعم على الموقع. اترك الحقل فارغاً إن لم ينطبق.')
                    ->columns(2)
                    ->components([
                        Select::make('city')
                            ->label('المحافظة')
                            ->options(SyrianGovernorate::options()),
                        TextInput::make('address')
                            ->label('العنوان')
                            ->placeholder('دمشق، المزة، شارع الجلاء')
                            ->maxLength(200),
                        // Days and times let the site say "مفتوح الآن" (the owner's decision a);
                        // a closing time before the opening one runs past midnight.
                        CheckboxList::make('open_days')
                            ->label('أيام الدوام')
                            ->options(OpeningHours::DAY_NAMES)
                            ->columns(['default' => 2, 'sm' => 4, 'lg' => 7])
                            ->requiredWith('opens_at,closes_at')
                            ->columnSpanFull(),
                        TimePicker::make('opens_at')
                            ->label('بيفتح الساعة')
                            ->seconds(false)
                            ->requiredWith('closes_at'),
                        TimePicker::make('closes_at')
                            ->label('بيسكّر الساعة')
                            ->seconds(false)
                            ->requiredWith('opens_at')
                            ->helperText('إذا بيسكّر بعد نص الليل اكتب ساعة الإغلاق (مثلاً 2:00). نفس ساعة الفتح = 24 ساعة.'),
                        TextInput::make('opening_hours')
                            ->label('ملاحظة على الدوام')
                            ->placeholder('الجمعة من 1 الظهر، وبرمضان من الإفطار للسحور')
                            ->helperText('اختيارية، تظهر تحت الساعات.')
                            ->maxLength(200)
                            ->columnSpanFull(),
                        TextInput::make('whatsapp')
                            ->label('واتساب')
                            ->tel()
                            ->placeholder('0912 345 678')
                            ->maxLength(32),
                        TextInput::make('instagram_url')
                            ->label('رابط إنستغرام')
                            ->url()
                            ->rules(['url:http,https'])
                            ->maxLength(255),
                        TextInput::make('facebook_url')
                            ->label('رابط فيسبوك')
                            ->url()
                            ->rules(['url:http,https'])
                            ->maxLength(255),
                        TextInput::make('delivery_note')
                            ->label('ملاحظة التوصيل')
                            ->placeholder('توصيل لكل دمشق، أو عبر تطبيق طلبات')
                            ->helperText('تظهر فقط إن كان يقدّم توصيلاً.')
                            ->maxLength(200)
                            ->columnSpanFull(),
                    ]),
                Section::make('الشعار')
                    ->components([
                        ImageUpload::apply(FileUpload::make('logo'))
                            ->label('الشعار')
                            ->disk('public')
                            ->directory('brands')
                            ->imageEditor()
                            ->avatar(),
                    ]),
            ]);
    }

    /** What saving the choice does: who gets what waits, and that nothing approved is touched. */
    private static function nutritionistHint(?Brand $brand, mixed $state): string
    {
        $chosen = filled($state) ? (int) $state : null;
        $now = $brand?->nutritionist_id !== null ? (int) $brand->nutritionist_id : null;
        if ($brand === null || $chosen === $now) {
            return $chosen === null
                ? 'إذا كان متعامل مع أخصائي من المنصة، اختاره: هو بيعتمد وصفاته وبيوصله إشعارها.'
                : 'هو بيعتمد وصفات هالعميل وبيوصله إشعارها. والمراجع بيضل فيه يعتمد عند الحاجة، بلا إشعارات.';
        }

        $waiting = app(ProductNotices::class)->readyCount($brand);
        $moved = $waiting ? 'عنده '.ArabicCount::meals($waiting).' بانتظار الاعتماد، بتنتقل لعنده بإشعار واحد. ' : '';

        return ($chosen === null
            ? ($waiting ? 'عنده '.ArabicCount::meals($waiting).' بانتظار الاعتماد، بترجع للمراجع بإشعار واحد. ' : 'وصفاته بيرجع يعتمدها المراجع. ')
            : 'بعد الحفظ بيصير هو المسؤول عن اعتماد وصفات هالعميل. '.$moved).'المعتمد بيضل معتمد.';
    }
}
