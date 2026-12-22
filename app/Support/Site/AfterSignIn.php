<?php

namespace App\Support\Site;

use App\Models\User;

/**
 * Where signing in leads when no page was asked for (the owner's decision 2a): the day, for
 * someone whose profile is complete; the homepage for the rest and for those who use the panel.
 */
final class AfterSignIn
{
    public static function url(User $user): string
    {
        $tracks = $user->profile?->canCalculate() && ! $user->canAccessPanel(filament()->getPanel('admin'));

        return route($tracks ? 'site.daily' : 'home');
    }
}
