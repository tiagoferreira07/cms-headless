<?php

namespace App\Blocks;

class ContactFormBlock extends Block
{
    public function type(): string
    {
        return 'contact-form';
    }

    public function name(): string
    {
        return 'Formulário de contacto';
    }

    public function category(): string
    {
        return 'Formulários';
    }

    public function position(): int
    {
        return 90;
    }

    public function description(): string
    {
        return 'Nome, email e mensagem; as mensagens ficam no painel.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'intro', 'label' => 'Introdução', 'type' => 'textarea', 'options' => ['max' => 500]],
            ['handle' => 'button_label', 'label' => 'Texto do botão', 'type' => 'text', 'options' => ['max' => 40]],
            ['handle' => 'success_message', 'label' => 'Mensagem de sucesso', 'type' => 'text', 'options' => ['max' => 200]],
        ];
    }

    public function example(): array
    {
        return [
            'title' => 'Fale connosco',
            'intro' => 'Deixe a sua mensagem e entramos em contacto.',
            'button_label' => 'Enviar',
            'success_message' => 'Obrigado! Respondemos em breve.',
        ];
    }
}
