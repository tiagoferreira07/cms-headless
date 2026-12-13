<?php

namespace App\Blocks;

class CardsBlock extends Block
{
    public function type(): string
    {
        return 'cards';
    }

    public function name(): string
    {
        return 'Cartões';
    }

    public function position(): int
    {
        return 50;
    }

    public function description(): string
    {
        return 'Lista de cartões com título, texto, imagem e link (serviços, vantagens).';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'intro', 'label' => 'Introdução', 'type' => 'textarea', 'options' => ['max' => 500]],
            ['handle' => 'columns', 'label' => 'Colunas', 'type' => 'select', 'options' => ['choices' => ['2', '3', '4']]],
            ['handle' => 'cards', 'label' => 'Cartões', 'type' => 'repeater', 'options' => [
                'item_label' => 'Cartão',
                'max' => 12,
                'fields' => [
                    ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
                    ['handle' => 'text', 'label' => 'Texto', 'type' => 'textarea'],
                    ['handle' => 'image', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
                    ['handle' => 'link', 'label' => 'Link', 'type' => 'link'],
                ],
            ]],
        ];
    }

    public function example(): array
    {
        return [
            'title' => 'Serviços',
            'columns' => '3',
            'cards' => [
                ['title' => 'Design', 'text' => 'Identidade e interfaces.'],
                ['title' => 'Desenvolvimento', 'text' => 'Sites rápidos e fáceis de gerir.'],
                ['title' => 'Conteúdo', 'text' => 'Texto e fotografia.'],
            ],
        ];
    }
}
