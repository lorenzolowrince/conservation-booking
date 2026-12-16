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

    /**
     * The ?area= filter of a list page (links from the area workspace), or
     * null. Stops with 403 when the area is not one of the user's areas.
     */
    protected function areaFilter(\Illuminate\Http\Request $request, string $permission): ?\App\Models\ConservationArea
    {
        $id = $request->integer('area');
        if (! $id) {
            return null;
        }
        $area = \App\Models\ConservationArea::find($id);
        if (! $area || ! $this->access()->allows($request->user(), $permission, $area)) {
            abort(403, 'You do not have access to this conservation area.');
        }

        return $area;
    }
}
