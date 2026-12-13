<?php

namespace App\Models;

use Database\Factories\FormSubmissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message sent through one of the site's forms (e.g. the contact form).
 *
 * data:    what the visitor wrote, e.g. {name, email, message}
 * ip_hash: HMAC-SHA256 of the visitor's IP with the APP_KEY, never the IP itself
 */
class FormSubmission extends Model
{
    /** @use HasFactory<FormSubmissionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['form', 'data', 'ip_hash', 'read_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** The visitor's IP as stored: a keyed hash, enough to spot repeated senders without keeping the address. */
    public static function hashIp(?string $ip): ?string
    {
        return $ip === null ? null : hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    /**
     * What the admin API returns for a message.
     *
     * @return array{id: int, form: string, data: array{name: ?string, email: ?string, message: ?string}, read_at: mixed, created_at: mixed}
     */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'form' => $this->form,
            'data' => [
                'name' => $this->data['name'] ?? null,
                'email' => $this->data['email'] ?? null,
                'message' => $this->data['message'] ?? null,
            ],
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
