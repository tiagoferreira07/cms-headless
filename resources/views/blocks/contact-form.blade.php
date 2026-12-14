{{--
    Formulário de contacto. Variables: $data (title, intro, button_label, success_message), $preview.
    Posts to POST /formularios/contacto (App\Http\Controllers\ContactFormController), which works without JavaScript:
    the visitor comes back here (#contacto) with the success message, or with the errors and what they wrote.
    The "website" field is a honeypot: people never see it, so only robots fill it in.
    In the editor's preview the form is not sent and shows no messages.
    Each error sits under its field and is linked to it (aria-describedby), so a screen reader reads it with the field.
    The title and the intro over the form on a phone, at its left from 1024 px. Fields 48 px high with 16 px text
    (so an iPhone does not zoom in).
--}}
@php
    $live = ! $preview && request()->hasSession();
    $sent = $live && session(\App\Http\Controllers\ContactFormController::SENT);
    $formErrors = $live && isset($errors) ? $errors->getBag(\App\Http\Controllers\ContactFormController::ERROR_BAG) : new \Illuminate\Support\MessageBag;
    $value = fn (string $field) => $live ? old($field) : null;
    $fieldClass = 'block min-h-12 w-full rounded-button border bg-paper px-4 py-3 text-base text-ink hover:border-muted focus-visible:border-ink focus-visible:outline-offset-1';
@endphp
<section id="contacto" class="site-container grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] lg:gap-16">
    <div>
        @if ($data['title'])<h2 class="font-display text-title font-semibold text-ink">{{ $data['title'] }}</h2>@endif
        @if ($data['intro'])<p class="mt-4 max-w-[30rem] text-lead text-body">{{ $data['intro'] }}</p>@endif
    </div>

    @if ($sent)
        <p class="self-start rounded-image bg-surface px-5 py-4 text-lead text-ink lg:col-start-2" role="status">{{ $data['success_message'] ?: 'Obrigado! A sua mensagem foi enviada.' }}</p>
    @else
        <form method="post" action="{{ url('/formularios/contacto') }}" class="grid max-w-[40rem] gap-5 lg:col-start-2">
            @csrf
            @if ($formErrors->has('form'))
                <p class="rounded-button border border-danger px-4 py-3 text-danger" role="alert">{{ $formErrors->first('form') }}</p>
            @endif
            @foreach ([
                'name' => ['label' => 'Nome', 'type' => 'text', 'max' => 200, 'autocomplete' => 'name', 'inputmode' => 'text', 'autocapitalize' => 'words'],
                'email' => ['label' => 'Email', 'type' => 'email', 'max' => 255, 'autocomplete' => 'email', 'inputmode' => 'email', 'autocapitalize' => 'off'],
                'message' => ['label' => 'Mensagem', 'type' => 'textarea', 'max' => 5000, 'autocomplete' => 'off', 'inputmode' => 'text', 'autocapitalize' => 'sentences'],
            ] as $field => $input)
                <div class="grid gap-1.5">
                    <label for="contacto-{{ $field }}" class="text-[15px] font-medium text-ink">{{ $input['label'] }}</label>
                    @if ($input['type'] === 'textarea')
                        <textarea id="contacto-{{ $field }}" name="{{ $field }}" required maxlength="{{ $input['max'] }}" rows="6" autocomplete="{{ $input['autocomplete'] }}" inputmode="{{ $input['inputmode'] }}" autocapitalize="{{ $input['autocapitalize'] }}"
                            @class([$fieldClass, 'border-danger' => $formErrors->has($field), 'border-line-strong' => ! $formErrors->has($field)])
                            @if ($formErrors->has($field)) aria-invalid="true" aria-describedby="contacto-{{ $field }}-erro" @endif>{{ $value($field) }}</textarea>
                    @else
                        <input id="contacto-{{ $field }}" name="{{ $field }}" type="{{ $input['type'] }}" value="{{ $value($field) }}" required maxlength="{{ $input['max'] }}" autocomplete="{{ $input['autocomplete'] }}" inputmode="{{ $input['inputmode'] }}" autocapitalize="{{ $input['autocapitalize'] }}" @if ($input['type'] === 'email') spellcheck="false" @endif
                            @class([$fieldClass, 'border-danger' => $formErrors->has($field), 'border-line-strong' => ! $formErrors->has($field)])
                            @if ($formErrors->has($field)) aria-invalid="true" aria-describedby="contacto-{{ $field }}-erro" @endif>
                    @endif
                    @if ($formErrors->has($field))
                        <span id="contacto-{{ $field }}-erro" class="text-sm text-danger">{{ $formErrors->first($field) }}</span>
                    @endif
                </div>
            @endforeach
            <div class="hidden" aria-hidden="true">
                <label>Não preencher <input name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <div class="pt-1"><button type="submit" class="inline-flex h-[50px] w-full items-center justify-center rounded-button bg-accent px-[22px] text-base font-medium text-on-accent hover:opacity-85 disabled:cursor-not-allowed sm:h-12 sm:w-auto sm:text-[15px]" @disabled($preview)>{{ $data['button_label'] ?: 'Enviar' }}</button></div>
        </form>
    @endif
</section>
