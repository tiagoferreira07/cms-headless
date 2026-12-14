<?php

namespace App\Blocks;

class SlideshowBlock extends Block
{
    public function type(): string
    {
        return 'slideshow';
    }

    public function name(): string
    {
        return 'Slideshow';
    }

    public function category(): string
    {
        return 'Destaque';
    }

    public function position(): int
    {
        return 5;
    }

    public function description(): string
    {
        return 'Fotografias e vídeos que passam um a um, cada um com o seu texto e botões.';
    }

    /**
     * A slide is a photo or a video (MP4 or WebM, without sound and in a loop); "image" is the photo,
     * or the video's cover while it loads and for visitors who prefer less movement.
     */
    public function fields(): array
    {
        return [
            ['handle' => 'slides', 'label' => 'Slides', 'type' => 'repeater', 'is_required' => true, 'options' => [
                'item_label' => 'title',
                'max' => 6,
                'fields' => [
                    ['handle' => 'kind', 'label' => 'Tipo', 'type' => 'select', 'options' => ['choices' => ['fotografia', 'vídeo']]],
                    ['handle' => 'image', 'label' => 'Imagem (a fotografia, ou a capa do vídeo)', 'type' => 'media', 'options' => ['accept' => 'image']],
                    ['handle' => 'image_mobile', 'label' => 'Imagem para telemóvel (opcional, ao alto)', 'type' => 'media', 'options' => ['accept' => 'image']],
                    ['handle' => 'video', 'label' => 'Vídeo (MP4 ou WebM)', 'type' => 'media', 'options' => ['accept' => 'video', 'show_if' => ['kind' => 'vídeo']]],
                    ['handle' => 'eyebrow', 'label' => 'Antetítulo', 'type' => 'text', 'options' => ['max' => 80]],
                    ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'is_required' => true, 'options' => ['max' => 160]],
                    ['handle' => 'text', 'label' => 'Texto', 'type' => 'textarea', 'options' => ['max' => 300]],
                    ['handle' => 'button_label', 'label' => 'Texto do botão principal', 'type' => 'text', 'options' => ['max' => 40]],
                    ['handle' => 'button_url', 'label' => 'Link do botão principal', 'type' => 'link'],
                    ['handle' => 'button2_label', 'label' => 'Texto do botão secundário', 'type' => 'text', 'options' => ['max' => 40]],
                    ['handle' => 'button2_url', 'label' => 'Link do botão secundário', 'type' => 'link'],
                    ['handle' => 'align', 'label' => 'Posição do texto', 'type' => 'select', 'options' => ['choices' => ['esquerda', 'centro']]],
                ],
            ]],
            ['handle' => 'height', 'label' => 'Altura', 'type' => 'select', 'options' => ['choices' => ['ecrã inteiro', 'grande', 'média']]],
            ['handle' => 'autoplay', 'label' => 'Passar sozinho', 'type' => 'boolean'],
            ['handle' => 'interval', 'label' => 'Segundos em cada slide', 'type' => 'number', 'options' => ['integer' => true, 'min' => 3, 'max' => 15]],
            ['handle' => 'overlay', 'label' => 'Escurecer as imagens (%)', 'type' => 'number', 'options' => ['integer' => true, 'min' => 0, 'max' => 80]],
        ];
    }

    public function example(): array
    {
        return [
            'slides' => [
                ['kind' => 'fotografia', 'eyebrow' => 'Estúdio de design', 'title' => 'Fazemos sites que trabalham por si', 'text' => 'Design e desenvolvimento à medida, do primeiro esboço ao lançamento.', 'button_label' => 'Ver trabalhos', 'button_url' => '/trabalhos', 'align' => 'esquerda'],
                ['kind' => 'fotografia', 'eyebrow' => 'Trabalho recente', 'title' => 'Uma marca nova para uma quinta do Douro', 'button_label' => 'Ver o projeto', 'button_url' => '/trabalhos', 'align' => 'esquerda'],
            ],
            'height' => 'ecrã inteiro',
            'autoplay' => true,
            'interval' => 6,
            'overlay' => 30,
        ];
    }
}
