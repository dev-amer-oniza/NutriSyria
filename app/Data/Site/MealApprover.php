<?php

namespace App\Data\Site;

/**
 * The nutritionist who approved a meal's values, as its page names them (the owner's decision 3a):
 * «راجعها واعتمدها: فلان، من أخصائيي التغذية، ويعمل مع …».
 */
final readonly class MealApprover
{
    public function __construct(
        /** As they show it on the site, else the account's. */
        public string $name,
        /** Their page on the site; null when it is not listed. */
        public ?string $url,
        /** Still linked to this meal's restaurant or brand (13a: the name outlives the link). */
        public bool $worksThere,
    ) {}
}
