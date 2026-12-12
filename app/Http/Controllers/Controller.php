<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Support\Role;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Stop unless the signed-in user may do $ability (Role::VIEW|EDIT|MANAGE) in the site.
     * A user who is not a member gets 404, so they cannot tell the site exists.
     */
    protected function authorizeSite(Request $request, Site $site, string $ability): void
    {
        $role = $request->user()->roleIn($site);

        abort_if($role === null, 404);
        abort_unless(Role::allows($role, $ability), 403, 'Your role in this site does not allow this action.');
    }

    protected function requireSuperAdmin(Request $request): void
    {
        abort_unless($request->user()->is_super_admin, 403, 'Only a super admin can do this.');
    }
}
