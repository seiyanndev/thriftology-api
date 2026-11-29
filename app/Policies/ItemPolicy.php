<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\Profile;
use Illuminate\Auth\Access\Response;

/**
 * Users can only reach their own items. Anyone else's item answers 404, so its existence isn't revealed.
 */
class ItemPolicy
{
    public function view(Profile $profile, Item $item): Response
    {
        return $this->ownedBy($profile, $item);
    }

    public function update(Profile $profile, Item $item): Response
    {
        return $this->ownedBy($profile, $item);
    }

    public function delete(Profile $profile, Item $item): Response
    {
        return $this->ownedBy($profile, $item);
    }

    private function ownedBy(Profile $profile, Item $item): Response
    {
        return $item->user_id === $profile->id ? Response::allow() : Response::denyAsNotFound();
    }
}
