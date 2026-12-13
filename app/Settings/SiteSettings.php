<?php

namespace App\Settings;

use App\Fields\FieldTypes;
use App\Fields\HtmlCleaner;
use App\Models\ContentCollection;
use App\Models\Field;
use App\Models\Site;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The site's settings (identity, contacts, social networks, default SEO), declared in code like the blocks.
 * Values live in sites.settings, keyed by field handle. Change groups() per client to add or remove settings.
 */
final class SiteSettings
{
    public function __construct(private HtmlCleaner $html) {}

    /**
     * @return list<array{handle: string, label: string, description: string, fields: list<array<string, mixed>>}>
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
        ];
    }

    /** groups() as the API returns it (options always an object). */
    public function toArray(): array
    {
        return array_map(fn (array $group) => [...$group, 'fields' => array_map(fn (array $field) => [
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
        $scope = (new ContentCollection)->forceFill(['site_id' => $site->id]);
        $sent = array_values(array_filter($this->fields(), fn (Field $field) => array_key_exists($field->handle, $values)));
        $values = FieldTypes::withoutMissingReferences($sent, $values, (string) $site->id);

        $rules = ['values' => ['required', 'array']];
        foreach ($sent as $field) {
            $rules += FieldTypes::valueRules($field, $scope, 'values.');
        }
        Validator::make(['values' => $values], $rules)->validate();

        $site->settings = array_merge($site->settings ?? [], FieldTypes::cleanItem($sent, $values, $this->html));
        $site->save();

        return $this->values($site);
    }
}
