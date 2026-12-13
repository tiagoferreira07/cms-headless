<?php

namespace App\Blocks;

class HeroBlock extends Block
{
    public function type(): string
    {
        return 'hero';
    }

    public function name(): string
    {
        return 'Herói';
    }

    public function category(): string
    {
        return 'Destaque';
    }

    public function position(): int
    {
        return 10;
    }

    public function description(): string
    {
        return 'Abertura da página com título grande, texto, imagem e botão.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'eyebrow', 'label' => 'Antetítulo', 'type' => 'text', 'options' => ['max' => 80]],
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'is_required' => true, 'options' => ['max' => 160]],
            ['handle' => 'subtitle', 'label' => 'Texto', 'type' => 'textarea', 'options' => ['max' => 500]],
            ['handle' => 'image', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'button_label', 'label' => 'Texto do botão', 'type' => 'text', 'options' => ['max' => 40]],
            ['handle' => 'button_url', 'label' => 'Link do botão', 'type' => 'link'],
        ];
    }

    public function example(): array
    {
        return [
            'eyebrow' => 'Estúdio de design',
            'title' => 'Fazemos sites que trabalham por si',
            'subtitle' => 'Design e desenvolvimento à medida, do primeiro esboço ao lançamento.',
            'button_label' => 'Falar connosco',
            'button_url' => '/contactos',
        ];
    }
}
