<?php

namespace App\Http\Controllers\Admin;

use App\Fields\FieldTypes;
use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionResource;
use App\Models\ContentCollection;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use App\Webhooks\WebhookEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The collection builder: content types and their fields.
 * Fields are sent as a full list and synced by handle.
 */
class CollectionController extends Controller
{
    private const HANDLE = 'regex:/^[a-z][a-z0-9_]*\z/';

    private const RESERVED_FIELDS = ['id', 'slug', 'status', 'published_at', 'created_at', 'updated_at', 'collection'];

    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(CollectionResource::collection($site->collections()->withCount('entries')->with('fields')->orderBy('name')->get()));
    }

    public function show(Request $request, Site $site, ContentCollection $collection): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(new CollectionResource($collection->load('fields')));
    }

    public function store(Request $request, Site $site, WebhookEvents $events, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $data = $this->validated($request, $site);

        $collection = DB::transaction(function () use ($site, $data) {
            $collection = $site->collections()->create($data);
            $this->syncFields($collection, $data['fields'] ?? []);

            return $collection;
        });
        $events->collection('collection.saved', $collection);
        $activity->record($site, $request->user(), 'collection.saved', $collection);

        return response()->json(new CollectionResource($collection->load('fields')), 201);
    }

    public function update(Request $request, Site $site, ContentCollection $collection, WebhookEvents $events, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $data = $this->validated($request, $site, $collection);

        DB::transaction(function () use ($collection, $data) {
            $collection->update($data);
            if (array_key_exists('fields', $data)) {
                $this->syncFields($collection, $data['fields']);
            }
        });
        $events->collection('collection.saved', $collection);
        $activity->record($site, $request->user(), 'collection.saved', $collection);

        return response()->json(new CollectionResource($collection->refresh()->load('fields')));
    }

    public function destroy(Request $request, Site $site, ContentCollection $collection, WebhookEvents $events, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $events->collection('collection.deleted', $collection);
        $collection->delete(); // fields and entries go with it (cascade)
        $activity->record($site, $request->user(), 'collection.deleted', $collection);

        return response()->json(null, 204);
    }

    private function validated(Request $request, Site $site, ?ContentCollection $collection = null): array
    {
        $required = $collection ? 'sometimes' : 'required';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:255'],
            'handle' => [$required, 'string', 'max:64', self::HANDLE,
                Rule::unique('collections', 'handle')->where('site_id', $site->id)->ignore($collection?->id)],
            'kind' => [$collection ? 'prohibited' : 'sometimes', Rule::in(ContentCollection::KINDS)],
            'settings' => ['sometimes', 'array'],
            'settings.slug_from' => ['sometimes', 'nullable', 'string'],
            'fields' => ['sometimes', 'array', 'max:100'],
            'fields.*.handle' => ['required', 'string', 'max:64', self::HANDLE, 'distinct', Rule::notIn(self::RESERVED_FIELDS)],
            'fields.*.label' => ['required', 'string', 'max:255'],
            'fields.*.type' => ['required', Rule::in(FieldTypes::TYPES)],
            'fields.*.options' => ['sometimes', 'array'],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.is_unique' => ['sometimes', 'boolean'],
        ]);

        $this->validateFieldOptions($site, $data, $collection);

        return $data;
    }

    /** Each field type checks its own options (choices for select, target for relation...). */
    private function validateFieldOptions(Site $site, array $data, ?ContentCollection $collection): void
    {
        $ownHandle = $data['handle'] ?? $collection?->handle;
        $errors = [];

        foreach ($data['fields'] ?? [] as $i => $field) {
            $rules = FieldTypes::optionRules($field['type']);
            $validator = Validator::make($field['options'] ?? [], $rules);
            foreach ($validator->errors()->messages() as $key => $messages) {
                $errors["fields.$i.options.$key"] = $messages;
            }

            if ($field['type'] === 'relation' && isset($field['options']['collection'])) {
                $target = $field['options']['collection'];
                $exists = $target === $ownHandle || $site->collections()->where('handle', $target)->exists();
                if (! $exists) {
                    $errors["fields.$i.options.collection"] = ["Não há nenhuma coleção com o handle «{$target}» neste site."];
                }
            }
        }

        $slugFrom = $data['settings']['slug_from'] ?? null;
        if ($slugFrom && isset($data['fields']) && ! collect($data['fields'])->contains('handle', $slugFrom)) {
            $errors['settings.slug_from'] = ['Tem de ser o handle de um dos campos.'];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function syncFields(ContentCollection $collection, array $fields): void
    {
        $handles = array_column($fields, 'handle');
        $collection->fields()->whereNotIn('handle', $handles)->delete();

        foreach (array_values($fields) as $order => $field) {
            $collection->fields()->updateOrCreate(['handle' => $field['handle']], [
                'label' => $field['label'],
                'type' => $field['type'],
                'options' => $field['options'] ?? [],
                'is_required' => $field['is_required'] ?? false,
                'is_unique' => $field['is_unique'] ?? false,
                'sort_order' => $order,
            ]);
        }
    }
}
