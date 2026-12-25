<?php

namespace App\Models\Contracts;

/** A record others are made of: it says why it may not be deleted, instead of a database error. */
interface RefusesDeletion
{
    /** Why not, in words for the person, or null when it may be deleted. */
    public function deletionBlocker(): ?string;
}
