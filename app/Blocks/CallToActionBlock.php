<?php

namespace App\Blocks;

class CallToActionBlock extends Block
{
    public function type(): string
    {
        return 'cta';
    }

    public function name(): string
    {
        return 'Chamada para ação';
    }

    public function category(): string
    {
        return 'Destaque';
    }

    public function position(): int
    {
        return 80;
    }

    public function description(): string
    {
        return 'Faixa com título, texto curto e botão.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'is_required' => true, 'options' => ['max' => 160]],
            ['handle' => 'text', 'label' => 'Texto', 'type' => 'textarea', 'options' => ['max' => 500]],
            ['handle' => 'button_label', 'label' => 'Texto do botão', 'type' => 'text', 'is_required' => true, 'options' => ['max' => 40]],
            ['handle' => 'button_url', 'label' => 'Link do botão', 'type' => 'link', 'is_required' => true],
            ['handle' => 'style', 'label' => 'Estilo', 'type' => 'select', 'options' => ['choices' => ['claro', 'escuro', 'destaque']]],
        ];
    }

    public function example(): array
    {
        return [
            'title' => 'Tem um projeto em mente?',
            'text' => 'Conte-nos a ideia. Respondemos em 24 horas.',
            'button_label' => 'Pedir orçamento',
            'button_url' => '/contactos',
            'style' => 'destaque',
        ];
    }
}
