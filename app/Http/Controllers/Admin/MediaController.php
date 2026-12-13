<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Site;
use App\Support\Activity;
use App\Support\MediaUsage;
use App\Support\Role;
use App\Webhooks\WebhookEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        $params = $request->validate([
            'type' => ['sometimes', 'in:image,other'],
            'q' => ['sometimes', 'string', 'max:200'],
            'ids' => ['sometimes', 'string', 'max:4000'],
        ]);

        $media = $site->media()
            ->when(($params['type'] ?? null) === 'image', fn ($q) => $q->where('mime_type', 'like', 'image/%'))
            ->when(($params['type'] ?? null) === 'other', fn ($q) => $q->where('mime_type', 'not like', 'image/%'))
            ->when($params['q'] ?? null, fn ($q, $t) => $q->where('filename', 'like', '%'.$t.'%'))
            ->when($params['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', array_filter(explode(',', $ids), fn ($id) => Str::isUuid($id))))
            ->latest()
            ->paginate(40)
            ->through(fn (Media $m) => $m->toPublicArray() + ['created_at' => $m->created_at]);

        return response()->json($media);
    }

    public function store(Request $request, Site $site, WebhookEvents $events, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $request->validate([
            // SVG is left out on purpose: it can carry scripts.
            'file' => ['required', 'file', 'max:'.config('cms.media.max_kb'), 'mimes:'.implode(',', config('cms.media.extensions'))],
            'alt' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $file = $request->file('file');
        $disk = config('cms.media.disk');
        $path = $file->store('sites/'.$site->id.'/'.now()->format('Y/m'), $disk); // random file name

        $media = new Media(['alt' => $request->input('alt')]);
        $media->forceFill([
            'site_id' => $site->id,
            'disk' => $disk,
            'path' => $path,
            'filename' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        if (str_starts_with((string) $media->mime_type, 'image/') && ($dims = @getimagesize($file->getRealPath()))) {
            [$media->width, $media->height] = $dims;
        }

        $media->save();
        $events->media('media.uploaded', $media);
        $activity->record($site, $request->user(), 'media.uploaded', $media);

        return response()->json($media->toPublicArray(), 201);
    }

    public function update(Request $request, Site $site, Media $media): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $media->update($request->validate(['alt' => ['present', 'nullable', 'string', 'max:255']]));

        return response()->json($media->toPublicArray());
    }

    /** Where the file is used: pages, entries and the site settings (see App\Support\MediaUsage). */
    public function usage(Request $request, Site $site, Media $media, MediaUsage $usage): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(['data' => $usage->of($site, $media)]);
    }

    /**
     * Moves the file to the trash. A file in use needs ?force=1, otherwise 409 with where it is used.
     * The file stays on the disk until cms:media-purge empties the trash (after 30 days).
     */
    public function destroy(Request $request, Site $site, Media $media, MediaUsage $usage, WebhookEvents $events, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        if (! $request->boolean('force') && ($usedIn = $usage->of($site, $media))) {
            return response()->json([
                'message' => 'Este ficheiro está a ser usado. Se o apagar, deixa de aparecer nesses sítios.',
                'usage' => $usedIn,
            ], 409);
        }

        $media->delete();
        $events->media('media.deleted', $media);
        $activity->record($site, $request->user(), 'media.deleted', $media);

        return response()->json(null, 204);
    }
}
