<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Webhook extends Model
{
    public const EVENTS = [
        'entry.created', 'entry.updated', 'entry.published', 'entry.unpublished', 'entry.deleted',
        'page.created', 'page.updated', 'page.published', 'page.unpublished', 'page.deleted',
        'collection.saved', 'collection.deleted',
        'media.uploaded', 'media.deleted',
    ];

    protected $fillable = ['name', 'url', 'events', 'is_active'];

    protected $hidden = ['secret'];

    protected $attributes = ['events' => '["*"]', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'secret' => 'encrypted',
            'is_active' => 'boolean',
            'last_delivery_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->latest('id');
    }

    /** The most recent attempt, for the list of webhooks (eager loaded in one query). */
    public function latestDelivery(): HasOne
    {
        return $this->hasOne(WebhookDelivery::class)->latestOfMany('id');
    }

    public static function newSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    public function listensTo(string $event): bool
    {
        return in_array('*', $this->events ?? [], true) || in_array($event, $this->events ?? [], true);
    }
}
