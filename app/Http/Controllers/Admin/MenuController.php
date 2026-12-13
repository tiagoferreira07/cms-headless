<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SaveMenu;
use App\Http\Controllers\Controller;
use App\Http\Resources\MenuResource;
use App\Models\Menu;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Menus of the site (topo, rodapé…). Each menu comes with all its items as a flat list;
 * the admin builds the tree from parent_id. Contract: docs/api-admin-paginas.md.
 */
class MenuController extends Controller
{
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(['data' => MenuResource::collection($site->menus()->with('items')->orderBy('name')->get())]);
    }

    public function show(Request $request, Site $site, Menu $menu): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(new MenuResource($menu->load('items')));
    }

    public function store(Request $request, Site $site, SaveMenu $save, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $menu = $save($site, null, $request->all());
        $activity->record($site, $request->user(), 'menu.created', $menu);

        return response()->json(new MenuResource($menu), 201);
    }

    /** Name, handle and, when "items" is sent, the whole tree of items. */
    public function update(Request $request, Site $site, Menu $menu, SaveMenu $save, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $menu = $save($site, $menu, $request->all());
        $activity->record($site, $request->user(), 'menu.updated', $menu);

        return response()->json(new MenuResource($menu));
    }

    public function destroy(Request $request, Site $site, Menu $menu, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $menu->delete();
        $activity->record($site, $request->user(), 'menu.deleted', $menu);

        return response()->json(null, 204);
    }
}
