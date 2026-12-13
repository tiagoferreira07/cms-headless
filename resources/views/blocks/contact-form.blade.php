{{--
    Formulário de contacto. Variables: $data (title, intro, button_label, success_message), $preview.
    Posts to POST /formularios/contacto (App\Http\Controllers\ContactFormController), which works without JavaScript:
    the visitor comes back here (#contacto) with the success message, or with the errors and what they wrote.
    The "website" field is a honeypot: people never see it, so only robots fill it in.
    In the editor's preview the form is not sent and shows no messages.
--}}
@php
    $live = ! $preview && request()->hasSession();
    $sent = $live && session(\App\Http\Controllers\ContactFormController::SENT);
    $formErrors = $live && isset($errors) ? $errors->getBag(\App\Http\Controllers\ContactFormController::ERROR_BAG) : new \Illuminate\Support\MessageBag;
    $value = fn (string $field) => $live ? old($field) : null;
    $fieldClass = 'w-full border bg-transparent px-3 py-2';
@endphp
<section id="contacto" class="max-w-2xl scroll-mt-6 py-12">
    @if ($data['title'])<h2 class="font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
    @if ($data['intro'])<p class="mt-4 text-lg text-muted">{{ $data['intro'] }}</p>@endif

    @if ($sent)
        <p class="mt-8 border border-line px-4 py-3" role="status">{{ $data['success_message'] ?: 'Obrigado! A sua mensagem foi enviada.' }}</p>
    @else
        <form method="post" action="{{ url('/formularios/contacto') }}" class="mt-8 grid gap-4">
            @csrf
            @if ($formErrors->has('form'))
                <p class="border border-accent px-4 py-3 text-accent" role="alert">{{ $formErrors->first('form') }}</p>
            @endif
            @foreach ([
                'name' => ['label' => 'Nome', 'type' => 'text', 'max' => 200, 'autocomplete' => 'name'],
                'email' => ['label' => 'Email', 'type' => 'email', 'max' => 255, 'autocomplete' => 'email'],
                'message' => ['label' => 'Mensagem', 'type' => 'textarea', 'max' => 5000, 'autocomplete' => 'off'],
            ] as $field => $input)
                <label class="grid gap-1">
                    <span>{{ $input['label'] }}</span>
                    @if ($input['type'] === 'textarea')
                        <textarea name="{{ $field }}" required maxlength="{{ $input['max'] }}" rows="5"
                            @class([$fieldClass, 'border-accent' => $formErrors->has($field), 'border-line' => ! $formErrors->has($field)])
                            @if ($formErrors->has($field)) aria-invalid="true" aria-describedby="contacto-{{ $field }}-erro" @endif>{{ $value($field) }}</textarea>
                    @else
                        <input name="{{ $field }}" type="{{ $input['type'] }}" value="{{ $value($field) }}" required maxlength="{{ $input['max'] }}" autocomplete="{{ $input['autocomplete'] }}"
                            @class([$fieldClass, 'border-accent' => $formErrors->has($field), 'border-line' => ! $formErrors->has($field)])
                            @if ($formErrors->has($field)) aria-invalid="true" aria-describedby="contacto-{{ $field }}-erro" @endif>
                    @endif
                    @if ($formErrors->has($field))
                        <span id="contacto-{{ $field }}-erro" class="text-sm text-accent">{{ $formErrors->first($field) }}</span>
                    @endif
                </label>
            @endforeach
            <div class="hidden" aria-hidden="true">
                <label>Não preencher <input name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <div><button type="submit" class="rounded-full bg-ink px-6 py-3 text-paper hover:bg-accent" @disabled($preview)>{{ $data['button_label'] ?: 'Enviar' }}</button></div>
        </form>
    @endif
</section>
