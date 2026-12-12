<?php

namespace App\Blocks;

class FaqBlock extends Block
{
    public function type(): string
    {
        return 'faq';
    }

    public function name(): string
    {
        return 'Perguntas frequentes';
    }

    public function position(): int
    {
        return 70;
    }

    public function description(): string
    {
        return 'Perguntas e respostas que abrem e fecham.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'items', 'label' => 'Perguntas', 'type' => 'repeater', 'options' => [
                'item_label' => 'Pergunta',
                'max' => 50,
                'fields' => [
                    ['handle' => 'question', 'label' => 'Pergunta', 'type' => 'text', 'is_required' => true],
                    ['handle' => 'answer', 'label' => 'Resposta', 'type' => 'richtext', 'is_required' => true],
                ],
            ]],
        ];
    }

    public function example(): array
    {
        return [
            'title' => 'Perguntas frequentes',
            'items' => [['question' => 'Quanto tempo demora um site?', 'answer' => '<p>Entre quatro e oito semanas.</p>']],
        ];
    }
}
