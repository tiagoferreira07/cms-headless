<?php

namespace App\Support;

/**
 * Roles a user can have inside one site, and what each one may do.
 *
 * view   – read collections, entries and media in the admin
 * edit   – create and change entries and media
 * manage – change the site itself: collections and fields, API keys, members
 */
final class Role
{
    public const OWNER = 'owner';

    public const EDITOR = 'editor';

    public const VIEWER = 'viewer';

    public const VIEW = 'view';

    public const EDIT = 'edit';

    public const MANAGE = 'manage';

    public const ALL = [self::OWNER, self::EDITOR, self::VIEWER];

    private const MAP = [
        self::OWNER => [self::VIEW, self::EDIT, self::MANAGE],
        self::EDITOR => [self::VIEW, self::EDIT],
        self::VIEWER => [self::VIEW],
    ];

    public static function allows(string $role, string $ability): bool
    {
        return in_array($ability, self::MAP[$role] ?? [], true);
    }
}
