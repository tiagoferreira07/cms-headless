<?php

namespace App\Support;

/**
 * How the site's header and footer look: the settings of the "Aparência" screen (groups "header" and
 * "footer" in App\Settings\SiteSettings) with a default for everything that was never set.
 * The layout (resources/views/site) reads $appearance, never these settings directly.
 */
final class Appearance
{
    /** Header layouts, in the order the panel shows them. The first is the default. */
    public const HEADER_LAYOUTS = ['classico', 'centrado', 'flutuante', 'ecra-inteiro'];

    /** Footer layouts, in the order the panel shows them. "colunas" is the default. */
    public const FOOTER_LAYOUTS = ['simples', 'colunas', 'grande'];

    /**
     * @param  array<string, mixed>  $settings  the site settings as the layout gets them (media fields as objects)
     * @return array{
     *     header: array{
     *         layout: string,
     *         sticky: bool,
     *         transparent: bool,
     *         button: array{label: string, url: string}|null,
     *         announcement: array{text: string, link: array{label: string, url: string}|null}|null,
     *         logo_light: array<string, mixed>|null,
     *     },
     *     footer: array{
     *         layout: string,
     *         dark: bool,
     *         show_menu: bool,
     *         show_contacts: bool,
     *         show_hours: bool,
     *         show_social: bool,
     *         show_back_to_top: bool,
     *         cta: array{title: string, text: string|null, button: array{label: string, url: string}|null}|null,
     *     },
     * }
     */
    public static function from(array $settings): array
    {
        $flag = fn (string $key, bool $default): bool => isset($settings[$key]) ? (bool) $settings[$key] : $default;
        $text = fn (string $key): ?string => is_string($settings[$key] ?? null) && trim($settings[$key]) !== '' ? $settings[$key] : null;
        $link = fn (string $label, string $url): ?array => $text($label) !== null && $text($url) !== null
            ? ['label' => $text($label), 'url' => $text($url)]
            : null;
        $choice = fn (string $key, array $choices, string $default): string => in_array($settings[$key] ?? null, $choices, true) ? $settings[$key] : $default;

        return [
            'header' => [
                'layout' => $choice('header_layout', self::HEADER_LAYOUTS, 'classico'),
                'sticky' => $flag('header_sticky', true),
                'transparent' => $flag('header_transparent', true),
                'button' => $flag('header_button', false) ? $link('header_button_label', 'header_button_url') : null,
                'announcement' => $flag('announcement', false) && $text('announcement_text') !== null
                    ? ['text' => $text('announcement_text'), 'link' => $link('announcement_link_label', 'announcement_url')]
                    : null,
                'logo_light' => is_array($settings['logo_light'] ?? null) ? $settings['logo_light'] : null,
            ],
            'footer' => [
                'layout' => $choice('footer_layout', self::FOOTER_LAYOUTS, 'colunas'),
                'dark' => $flag('footer_dark', false),
                'show_menu' => $flag('footer_show_menu', true),
                'show_contacts' => $flag('footer_show_contacts', true),
                'show_hours' => $flag('footer_show_hours', true),
                'show_social' => $flag('footer_show_social', true),
                'show_back_to_top' => $flag('footer_show_back_to_top', true),
                'cta' => $text('footer_cta_title') !== null
                    ? ['title' => $text('footer_cta_title'), 'text' => $text('footer_cta_text'), 'button' => $link('footer_cta_button_label', 'footer_cta_button_url')]
                    : null,
            ],
        ];
    }
}
