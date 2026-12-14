<?php

namespace App\Settings;

use App\Fields\FieldTypes;
use App\Fields\HtmlCleaner;
use App\Models\ContentCollection;
use App\Models\Field;
use App\Models\Site;
use App\Support\Appearance;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The site's settings (identity, contacts, social networks, default SEO, header and footer), declared in code like the blocks.
 * Values live in sites.settings, keyed by field handle. Change groups() per client to add or remove settings.
 */
final class SiteSettings
{
    public function __construct(private HtmlCleaner $html) {}

    /**
     * Each group belongs to a screen of the panel: "settings" (Definições, the default) or "appearance" (Aparência).
     *
     * @return list<array{handle: string, label: string, description: string, screen?: string, fields: list<array<string, mixed>>}>
     */
    public function groups(): array
    {
        return [
            ['handle' => 'identity', 'label' => 'Identidade', 'description' => 'Logótipo e cores do site.', 'fields' => [
                ['handle' => 'logo', 'label' => 'Logótipo', 'type' => 'media', 'options' => ['accept' => 'image']],
                ['handle' => 'favicon', 'label' => 'Ícone do separador', 'type' => 'media', 'options' => ['accept' => 'image']],
                ['handle' => 'color_primary', 'label' => 'Cor principal', 'type' => 'color'],
                ['handle' => 'color_accent', 'label' => 'Cor de destaque', 'type' => 'color'],
                ['handle' => 'tagline', 'label' => 'Frase curta', 'type' => 'text', 'options' => ['max' => 160]],
            ]],
            ['handle' => 'contacts', 'label' => 'Contactos', 'description' => 'Aparecem no rodapé e na página de contactos.', 'fields' => [
                ['handle' => 'email', 'label' => 'Email', 'type' => 'email'],
                ['handle' => 'phone', 'label' => 'Telefone', 'type' => 'text', 'options' => ['max' => 40]],
                ['handle' => 'address', 'label' => 'Morada', 'type' => 'textarea', 'options' => ['max' => 500]],
                ['handle' => 'opening_hours', 'label' => 'Horário', 'type' => 'textarea', 'options' => ['max' => 500]],
                ['handle' => 'map_url', 'label' => 'Link do mapa', 'type' => 'url'],
            ]],
            ['handle' => 'social', 'label' => 'Redes sociais', 'description' => 'Links completos para os perfis.', 'fields' => [
                ['handle' => 'instagram', 'label' => 'Instagram', 'type' => 'url'],
                ['handle' => 'facebook', 'label' => 'Facebook', 'type' => 'url'],
                ['handle' => 'linkedin', 'label' => 'LinkedIn', 'type' => 'url'],
                ['handle' => 'youtube', 'label' => 'YouTube', 'type' => 'url'],
            ]],
            ['handle' => 'seo', 'label' => 'SEO por omissão', 'description' => 'Usado nas páginas que não têm SEO próprio.', 'fields' => [
                ['handle' => 'seo_title_suffix', 'label' => 'Sufixo do título', 'type' => 'text', 'options' => ['max' => 60]],
                ['handle' => 'seo_description', 'label' => 'Descrição', 'type' => 'textarea', 'options' => ['max' => 300]],
                ['handle' => 'seo_image', 'label' => 'Imagem de partilha', 'type' => 'media', 'options' => ['accept' => 'image']],
            ]],
            // Screen "Aparência": how the header and the footer look. App\Support\Appearance gives the layout these values with their defaults.
            ['handle' => 'header', 'label' => 'Cabeçalho', 'description' => 'A forma do cabeçalho e o que mostra.', 'screen' => 'appearance', 'fields' => [
                ['handle' => 'header_layout', 'label' => 'Forma', 'type' => 'select', 'options' => ['choices' => Appearance::HEADER_LAYOUTS]],
                ['handle' => 'header_sticky', 'label' => 'Fixo no topo', 'type' => 'boolean'],
                ['handle' => 'header_transparent', 'label' => 'Transparente sobre a primeira imagem', 'type' => 'boolean'],
                ['handle' => 'header_button', 'label' => 'Botão de destaque', 'type' => 'boolean'],
                ['handle' => 'header_button_label', 'label' => 'Texto do botão', 'type' => 'text', 'options' => ['max' => 40]],
                ['handle' => 'header_button_url', 'label' => 'Link do botão', 'type' => 'link'],
                ['handle' => 'announcement', 'label' => 'Barra de aviso', 'type' => 'boolean'],
                ['handle' => 'announcement_text', 'label' => 'Texto do aviso', 'type' => 'text', 'options' => ['max' => 160]],
                ['handle' => 'announcement_link_label', 'label' => 'Texto do link do aviso', 'type' => 'text', 'options' => ['max' => 40]],
                ['handle' => 'announcement_url', 'label' => 'Link do aviso', 'type' => 'link'],
                ['handle' => 'logo_light', 'label' => 'Logótipo claro, para usar por cima de imagens', 'type' => 'media', 'options' => ['accept' => 'image']],
            ]],
            ['handle' => 'footer', 'label' => 'Rodapé', 'description' => 'A forma do rodapé e o que mostra.', 'screen' => 'appearance', 'fields' => [
                ['handle' => 'footer_layout', 'label' => 'Forma', 'type' => 'select', 'options' => ['choices' => Appearance::FOOTER_LAYOUTS]],
                ['handle' => 'footer_dark', 'label' => 'Fundo escuro', 'type' => 'boolean'],
                ['handle' => 'footer_show_menu', 'label' => 'Links do Menu do rodapé', 'type' => 'boolean'],
                ['handle' => 'footer_show_contacts', 'label' => 'Email, telefone e morada', 'type' => 'boolean'],
                ['handle' => 'footer_show_hours', 'label' => 'Horário', 'type' => 'boolean'],
                ['handle' => 'footer_show_social', 'label' => 'Redes sociais', 'type' => 'boolean'],
                ['handle' => 'footer_show_back_to_top', 'label' => 'Link «Voltar ao topo»', 'type' => 'boolean'],
                ['handle' => 'footer_cta_title', 'label' => 'Título da chamada para contacto', 'type' => 'text', 'options' => ['max' => 120]],
                ['handle' => 'footer_cta_text', 'label' => 'Texto da chamada para contacto', 'type' => 'textarea', 'options' => ['max' => 300]],
                ['handle' => 'footer_cta_button_label', 'label' => 'Texto do botão da chamada', 'type' => 'text', 'options' => ['max' => 40]],
                ['handle' => 'footer_cta_button_url', 'label' => 'Link do botão da chamada', 'type' => 'link'],
            ]],
        ];
    }

    /** groups() as the API returns it (options always an object). */
    public function toArray(): array
    {
        return array_map(fn (array $group) => [...$group, 'screen' => $group['screen'] ?? 'settings', 'fields' => array_map(fn (array $field) => [
            'handle' => $field['handle'],
            'label' => $field['label'],
            'type' => $field['type'],
            'is_required' => false,
            'options' => (object) ($field['options'] ?? []),
        ], $group['fields'])], $this->groups());
    }

    /** @return list<Field> */
    public function fields(): array
    {
        $fields = [];
        foreach ($this->groups() as $group) {
            foreach ($group['fields'] as $definition) {
                $fields[] = new Field($definition + ['is_required' => false, 'options' => []]);
            }
        }

        return $fields;
    }

    /**
     * Every setting with its current value (null when not set).
     *
     * @return array<string, mixed>
     */
    public function values(Site $site): array
    {
        $values = [];
        foreach ($this->fields() as $field) {
            $values[$field->handle] = $site->settings[$field->handle] ?? null;
        }

        return $values;
    }

    /**
     * Validates and stores the settings sent; the others keep their value. Errors are keyed "values.<handle>".
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function update(Site $site, array $values): array
    {
        $site->settings = array_merge($site->settings ?? [], $this->validated($site, $values));
        $site->save();

        return $this->values($site);
    }

    /**
     * The settings sent, validated and cleaned as update() stores them, without storing anything (update() uses it,
     * and so does the preview of the "Aparência" screen): only known settings, rich text cleaned, references to files
     * in the trash dropped (FieldTypes::withoutMissingReferences). Errors are keyed "values.<handle>".
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validated(Site $site, array $values): array
    {
        $scope = (new ContentCollection)->forceFill(['site_id' => $site->id]);
        $sent = array_values(array_filter($this->fields(), fn (Field $field) => array_key_exists($field->handle, $values)));
        $values = FieldTypes::withoutMissingReferences($sent, $values, (string) $site->id);

        $rules = ['values' => ['required', 'array']];
        foreach ($sent as $field) {
            $rules += FieldTypes::valueRules($field, $scope, 'values.');
        }
        Validator::make(['values' => $values], $rules)->validate();

        return FieldTypes::cleanItem($sent, $values, $this->html);
    }
}
