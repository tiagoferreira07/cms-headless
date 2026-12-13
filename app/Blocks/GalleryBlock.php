<?php

namespace App\Blocks;

class GalleryBlock extends Block
{
    public function type(): string
    {
        return 'gallery';
    }

    public function name(): string
    {
        return 'Galeria';
    }

    public function category(): string
    {
        return 'Multimédia';
    }

    public function position(): int
    {
        return 40;
    }

    public function description(): string
    {
        return 'Grelha de imagens.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'images', 'label' => 'Imagens', 'type' => 'media', 'options' => ['accept' => 'image', 'multiple' => true]],
            ['handle' => 'columns', 'label' => 'Colunas', 'type' => 'select', 'options' => ['choices' => ['2', '3', '4']]],
        ];
    }

    public function example(): array
    {
        return ['title' => 'Trabalho recente', 'images' => [], 'columns' => '3'];
    }
}
