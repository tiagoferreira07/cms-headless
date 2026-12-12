<?php

namespace App\Http\Controllers;

use App\Blocks\BlockRenderer;
use App\Blocks\BlockValidator;
use App\Models\Page;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Live preview for the page editor.
 *
 *  - page():   the editor's iframe. Opened with the signed preview_url from the page API (30 min, this page only);
 *              draws the saved page with the site's own layout and block views.
 *  - render(): the editor posts the unsaved draft; returns only the blocks' HTML, which the editor
 *              swaps into [data-cms-blocks] inside the iframe. Nothing is saved.
 */
class PreviewController extends Controller
{
    public function page(Page $page, BlockRenderer $renderer): Response
    {
        $page->load('site');

        return response()
            ->view('site.'.$page->template, [
                'site' => $page->site,
                'page' => $page,
                'blocksHtml' => $renderer->render($page->site, $page->blocks, preview: true),
                'preview' => true,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    public function render(Request $request, Site $site, BlockValidator $validator, BlockRenderer $renderer): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $request->validate([
            'page' => ['required', 'array'],
            'page.title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'page.blocks' => ['sometimes', 'array'],
        ]);

        $blocks = $validator->validate($site, $request->input('page.blocks', []));

        return response()->json(['html' => $renderer->render($site, $blocks, preview: true)]);
    }
}
