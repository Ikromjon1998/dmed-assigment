<?php

namespace App\Policies;

use App\Models\Image;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ImagePolicy
{
    public function view(User $user, Image $image): Response
    {
        return $this->ownedBy($user, $image);
    }

    public function delete(User $user, Image $image): Response
    {
        return $this->ownedBy($user, $image);
    }

    /**
     * Someone else's image is reported as "not found" rather than "forbidden",
     * so the API does not reveal which image ids exist.
     */
    private function ownedBy(User $user, Image $image): Response
    {
        return $image->user()->is($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
