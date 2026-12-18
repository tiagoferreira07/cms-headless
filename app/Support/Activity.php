<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\ApiKey;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Models\Webhook;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the site's activity log ("who did what and when"), shown on the admin home screen.
 * Actions use the same names as the webhook events: page.published, entry.updated, media.uploaded…
 *
 * It also keeps security events (sign-ins, accounts, members, API keys, webhooks). Those never carry
 * a password, a key or a secret: at most the names of the fields that changed.
 */
final class Activity
{
    /** Shown only to members who manage the site (owners and super admins). */
    public const SECURITY_ACTIONS = [
        'auth.login', 'auth.failed', 'auth.password_reset',
        'user.created', 'user.updated', 'user.password_changed', 'user.deleted',
        'user.two_factor_enabled', 'user.two_factor_disabled', 'user.recovery_codes_regenerated',
        'member.added', 'member.role_changed', 'member.removed',
        'api_key.created', 'api_key.revoked',
        'webhook.created', 'webhook.updated', 'webhook.deleted', 'webhook.secret_rotated',
    ];

    private const SUBJECT_TYPES = [
        Page::class => 'page',
        Entry::class => 'entry',
        Media::class => 'media',
        Menu::class => 'menu',
        ContentCollection::class => 'collection',
        Site::class => 'site',
        User::class => 'user',
        ApiKey::class => 'api_key',
        Webhook::class => 'webhook',
    ];

    /** Columns that change on every save and say nothing to a reader of the log. */
    private const IGNORED_CHANGES = ['updated_at', 'created_at', 'updated_by', 'created_by', 'published_event_at', 'edit_version'];

    /** @param  array<string, mixed>  $changes */
    public function record(?Site $site, ?User $user, string $action, ?Model $subject = null, array $changes = []): ActivityLog
    {
        return ActivityLog::create([
            'site_id' => $site?->id,
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject ? (self::SUBJECT_TYPES[$subject::class] ?? class_basename($subject)) : null,
            'subject_id' => $subject?->getKey() === null ? null : (string) $subject->getKey(),
            'subject_label' => $subject ? $this->labelOf($subject) : null,
            'changes' => $changes,
        ]);
    }

    /**
     * For events of the whole install (sign-ins, accounts): they go to the install's one site,
     * or to no site when it does not exist yet.
     *
     * @param  array<string, mixed>  $changes
     */
    public function recordForInstall(?User $user, string $action, ?Model $subject = null, array $changes = []): ActivityLog
    {
        return $this->record(Site::query()->oldest()->first(), $user, $action, $subject, $changes);
    }

    /**
     * The names of the columns a save changed (for "changes": {"fields": [...]}).
     *
     * @return array{fields?: list<string>}
     */
    public function changedFields(Model $model): array
    {
        $fields = array_values(array_diff(array_keys($model->getChanges()), self::IGNORED_CHANGES));

        return $fields ? ['fields' => $fields] : [];
    }

    private function labelOf(Model $subject): ?string
    {
        $label = match (true) {
            $subject instanceof Page => $subject->title,
            $subject instanceof Media => $subject->filename,
            $subject instanceof Menu, $subject instanceof ContentCollection, $subject instanceof Site,
            $subject instanceof User, $subject instanceof ApiKey, $subject instanceof Webhook => $subject->name,
            $subject instanceof Entry => collect($subject->data)->first(fn ($value) => is_string($value) && $value !== '') ?? $subject->slug,
            default => null,
        };

        return $label === null ? null : mb_strimwidth(strip_tags($label), 0, 250, '…');
    }
}
