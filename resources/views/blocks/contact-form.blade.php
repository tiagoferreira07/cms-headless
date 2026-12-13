{{--
    Formulário de contacto. Variables: $data (title, intro, button_label, success_message), $preview.
    Posts to POST /formularios/contacto (App\Http\Controllers\ContactFormController), which works without JavaScript:
    the visitor comes back here (#contacto) with the success message, or with the errors and what they wrote.
    The "website" field is a honeypot: people never see it, so only robots fill it in.
    In the editor's preview the form is not sent and shows no messages.
    Each error sits under its field and is linked to it (aria-describedby), so a screen reader reads it with the field.
--}}
@php
    $live = ! $preview && request()->hasSession();
    $sent = $live && session(\App\Http\Controllers\ContactFormController::SENT);
    $formErrors = $live && isset($errors) ? $errors->getBag(\App\Http\Controllers\ContactFormController::ERROR_BAG) : new \Illuminate\Support\MessageBag;
    $value = fn (string $field) => $live ? old($field) : null;
    $fieldClass = 'block min-h-11 w-full rounded-none border bg-transparent px-3 py-2.5 text-base';
@endphp
<section id="contacto" class="max-w-2xl py-section">
    @if ($data['title'])<h2 class="font-serif text-title tracking-tight">{{ $data['title'] }}</h2>@endif
    @if ($data['intro'])<p class="mt-4 text-lead text-muted">{{ $data['intro'] }}</p>@endif

    @if ($sent)
        <p class="mt-8 border border-line px-4 py-3 text-lead" role="status">{{ $data['success_message'] ?: 'Obrigado! A sua mensagem foi enviada.' }}</p>
    @else
        <form method="post" action="{{ url('/formularios/contacto') }}" class="mt-8 grid gap-5">
            @csrf
            @if ($formErrors->has('form'))
                <p class="border border-accent px-4 py-3 text-accent" role="alert">{{ $formErrors->first('form') }}</p>
            @endif
            @foreach ([
                'name' => ['label' => 'Nome', 'type' => 'text', 'max' => 200, 'autocomplete' => 'name', 'inputmode' => 'text', 'autocapitalize' => 'words'],
                'email' => ['label' => 'Email', 'type' => 'email', 'max' => 255, 'autocomplete' => 'email', 'inputmode' => 'email', 'autocapitalize' => 'off'],
                'message' => ['label' => 'Mensagem', 'type' => 'textarea', 'max' => 5000, 'autocomplete' => 'off', 'inputmode' => 'text', 'autocapitalize' => 'sentences'],
            ] as $field => $input)
                <div class="grid gap-1.5">
                    <label for="contacto-{{ $field }}">{{ $input['label'] }}</label>
                    @if ($input['type'] === 'textarea')
                        <textarea id="contacto-{{ $field }}" name="{{ $field }}" required maxlength="{{ $input['max'] }}" rows="6" autocomplete="{{ $input['autocomplete'] }}" inputmode="{{ $input['inputmode'] }}" autocapitalize="{{ $input['autocapitalize'] }}"
                            @class([$fieldClass, 'border-accent' => $formErrors->has($field), 'border-line' => ! $formErrors->has($field)])
                            @if ($formErrors->has($field)) aria-invalid="true" aria-describedby="contacto-{{ $field }}-erro" @endif>{{ $value($field) }}</textarea>
                    @else
                        <input id="contacto-{{ $field }}" name="{{ $field }}" type="{{ $input['type'] }}" value="{{ $value($field) }}" required maxlength="{{ $input['max'] }}" autocomplete="{{ $input['autocomplete'] }}" inputmode="{{ $input['inputmode'] }}" autocapitalize="{{ $input['autocapitalize'] }}" @if ($input['type'] === 'email') spellcheck="false" @endif
                            @class([$fieldClass, 'border-accent' => $formErrors->has($field), 'border-line' => ! $formErrors->has($field)])
                            @if ($formErrors->has($field)) aria-invalid="true" aria-describedby="contacto-{{ $field }}-erro" @endif>
                    @endif
                    @if ($formErrors->has($field))
                        <span id="contacto-{{ $field }}-erro" class="text-sm text-accent">{{ $formErrors->first($field) }}</span>
                    @endif
                </div>
            @endforeach
            <div class="hidden" aria-hidden="true">
                <label>Não preencher <input name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <div><button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full bg-ink px-6 py-2.5 text-[15px] text-paper hover:bg-accent disabled:cursor-not-allowed" @disabled($preview)>{{ $data['button_label'] ?: 'Enviar' }}</button></div>
        </form>
    @endif
</section>
