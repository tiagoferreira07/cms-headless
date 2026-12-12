<?php

namespace App\Blocks;

class TextBlock extends Block
{
    public function type(): string
    {
        return 'text';
    }

    public function name(): string
    {
        return 'Texto';
    }

    public function position(): int
    {
        return 20;
    }

    public function description(): string
    {
        return 'Título opcional e texto formatado.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'body', 'label' => 'Texto', 'type' => 'richtext', 'is_required' => true],
            ['handle' => 'align', 'label' => 'Alinhamento', 'type' => 'select', 'options' => ['choices' => ['esquerda', 'centro']]],
        ];
    }

    public function example(): array
    {
        return [
            'title' => 'Sobre nós',
            'body' => '<p>Somos uma equipa pequena que trabalha de perto com cada cliente.</p>',
            'align' => 'esquerda',
        ];
    }
}
