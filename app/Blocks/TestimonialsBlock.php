<?php

namespace App\Blocks;

class TestimonialsBlock extends Block
{
    public function type(): string
    {
        return 'testimonials';
    }

    public function name(): string
    {
        return 'Testemunhos';
    }

    public function position(): int
    {
        return 60;
    }

    public function description(): string
    {
        return 'Citações de clientes com nome, cargo e fotografia.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'items', 'label' => 'Testemunhos', 'type' => 'repeater', 'options' => [
                'item_label' => 'Testemunho',
                'max' => 12,
                'fields' => [
                    ['handle' => 'quote', 'label' => 'Citação', 'type' => 'textarea', 'is_required' => true],
                    ['handle' => 'author', 'label' => 'Nome', 'type' => 'text', 'is_required' => true],
                    ['handle' => 'role', 'label' => 'Cargo ou empresa', 'type' => 'text'],
                    ['handle' => 'photo', 'label' => 'Fotografia', 'type' => 'media', 'options' => ['accept' => 'image']],
                ],
            ]],
        ];
    }

    public function example(): array
    {
        return [
            'title' => 'O que dizem os clientes',
            'items' => [['quote' => 'Um site novo em seis semanas, sem dores de cabeça.', 'author' => 'Marta Silva', 'role' => 'Padaria Aurora']],
        ];
    }
}
