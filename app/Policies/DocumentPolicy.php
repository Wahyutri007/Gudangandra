<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    public function view(User $user, Document $doc): bool
    {
        return $user->active && array_key_exists($doc->type, config('warehouse.types'))
            && ($user->isAdmin() || ($user->isCashier() && in_array($doc->type, config('warehouse.warehouse_types'), true)));
    }

    public function update(User $user, Document $doc): bool
    {
        return $this->view($user, $doc) && ($user->isAdmin() || $doc->user_id === $user->id);
    }
}
