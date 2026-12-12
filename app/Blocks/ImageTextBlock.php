<?php

namespace App\Blocks;

class ImageTextBlock extends Block
{
    public function type(): string
    {
        return 'image-text';
    }

    public function name(): string
    {
        return 'Imagem e texto';
    }

    public function position(): int
    {
        return 30;
    }

    public function description(): string
    {
        return 'Imagem de um lado e texto do outro, com botão opcional.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'body', 'label' => 'Texto', 'type' => 'richtext'],
            ['handle' => 'image', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'image_position', 'label' => 'Posição da imagem', 'type' => 'select', 'options' => ['choices' => ['esquerda', 'direita']]],
            ['handle' => 'button_label', 'label' => 'Texto do botão', 'type' => 'text', 'options' => ['max' => 40]],
            ['handle' => 'button_url', 'label' => 'Link do botão', 'type' => 'link'],
        ];
    }

    public function example(): array
    {
        return [
            'title' => 'Como trabalhamos',
            'body' => '<p>Começamos por ouvir. Depois desenhamos, testamos e afinamos até estar certo.</p>',
            'image_position' => 'direita',
        ];
    }
}
