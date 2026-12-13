<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The admin's Mensagens: what visitors sent through the site's contact form, newest first. */
class FormSubmissionController extends Controller
{
    public const PER_PAGE = 25;

    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        $params = $request->validate(['status' => ['sometimes', 'in:unread,all']]);

        $submissions = $site->submissions()
            ->when(($params['status'] ?? 'all') === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->through(fn (FormSubmission $submission) => $submission->toAdminArray());

        return response()->json([
            ...$submissions->toArray(),
            'unread_count' => $site->submissions()->whereNull('read_at')->count(),
        ]);
    }

    public function update(Request $request, Site $site, FormSubmission $submission): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $read = $request->validate(['read' => ['required', 'boolean']])['read'];

        // Marking a message read again keeps the time it was first read.
        $submission->read_at = $read ? ($submission->read_at ?? now()) : null;
        $submission->save();

        return response()->json($submission->toAdminArray());
    }

    public function destroy(Request $request, Site $site, FormSubmission $submission): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $submission->delete();

        return response()->json(null, 204);
    }
}
