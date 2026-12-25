<?php

namespace App\Auth;

use App\Enums\ConsultationStatus;
use App\Models\Brand;
use App\Models\ConsultationRequest;
use App\Models\User;
use App\Policies\UserPolicy;

/**
 * Account changes that would lock the system out or let someone raise their own rights. The
 * user form checks these before saving; each returns the Arabic reason, or null when allowed.
 */
final class AccountRules
{
    public static function roleChange(?User $target, ?string $newRole, ?User $actor): ?string
    {
        if ($target === null || ! $target->isSuperAdmin() || $newRole === Access::SUPER_ADMIN) {
            return null;
        }
        if ($actor !== null && $target->is($actor)) {
            return 'لا يمكنك إزالة دور مدير النظام عن حسابك.';
        }
        if (UserPolicy::isLastSuperAdmin($target)) {
            return 'هذا آخر مدير نظام فعّال: أضف مديراً آخر قبل تغيير دوره.';
        }

        return null;
    }

    public static function deactivation(?User $target, bool $active, ?User $actor): ?string
    {
        if ($target === null || $active) {
            return null;
        }
        if ($actor !== null && $target->is($actor)) {
            return 'لا يمكنك إيقاف حسابك.';
        }
        if (UserPolicy::isLastSuperAdmin($target)) {
            return 'هذا آخر مدير نظام فعّال: لا يمكن إيقافه.';
        }

        return null;
    }

    /** What deleting an account undoes for other people, for the admin about to do it. */
    public static function deletionWarning(User $target): string
    {
        $clients = ConsultationRequest::query()->where('nutritionist_id', $target->id)->where('status', ConsultationStatus::Accepted)->count();
        $brands = Brand::query()->where('nutritionist_id', $target->id)->count();
        $owned = $target->brands()->count();

        return implode(' ', array_filter([
            'بينحذف الحساب وكل بياناته، وما في رجعة. إذا بدك توقفه بس، طفّي «الحساب فعّال».',
            $clients ? "بينتهي ارتباطه مع المراجعين ({$clients})، وبترجع أرقامهم لحساب المنصة." : null,
            $brands ? "العملاء المربوطين فيه ({$brands}) بترجع وصفاتهم للمراجع." : null,
            $owned ? "مطاعمه ({$owned}) بتضل، بس بلا مسؤول." : null,
        ]));
    }
}
