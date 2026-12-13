<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;

abstract class Controller
{
    protected function access(): AccessControl
    {
        return app(AccessControl::class);
    }

    /**
     * Stop with 403 unless the signed-in user holds the permission in this
     * area (an id, a ConservationArea or any record that belongs to one).
     * Used for area ids that arrive in the request body, which route
     * middleware cannot see.
     */
    protected function authorizeArea(string $permission, mixed $area): void
    {
        if (! $this->access()->allows(auth()->user(), $permission, $area)) {
            abort(403, 'You do not have access to this conservation area.');
        }
    }
}
