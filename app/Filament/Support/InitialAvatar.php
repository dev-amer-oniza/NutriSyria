<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * The first letter of a name on pine, drawn here. Filament's own is a picture from ui-avatars.com:
 * a request to another site on every page, and a broken image where that site is slow or blocked.
 */
final class InitialAvatar implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $letter = e(mb_strtoupper(mb_substr(trim(Filament::getNameForDefaultAvatar($record)), 0, 1)));

        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#0f3d32"/>'
            .'<text x="32" y="33" fill="#f7f2ec" font-family="sans-serif" font-size="30" text-anchor="middle" dominant-baseline="central">'
            .$letter.'</text></svg>');
    }
}
