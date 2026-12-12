{{--
    Formulário de contacto. Variables: $data (title, intro, button_label, success_message).
    Sends to the forms endpoint (contact form handle "contacto"). The "website" field is a honeypot.
--}}
<section class="max-w-2xl py-12">
    @if ($data['title'])<h2 class="font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
    @if ($data['intro'])<p class="mt-4 text-lg text-muted">{{ $data['intro'] }}</p>@endif
    <form method="post" action="{{ url('/formularios/contacto') }}" class="mt-8 grid gap-4" data-success="{{ $data['success_message'] ?? 'Obrigado!' }}">
        @csrf
        <label class="grid gap-1"><span>Nome</span><input name="name" required maxlength="200" class="border border-line bg-transparent px-3 py-2"></label>
        <label class="grid gap-1"><span>Email</span><input name="email" type="email" required maxlength="255" class="border border-line bg-transparent px-3 py-2"></label>
        <label class="grid gap-1"><span>Mensagem</span><textarea name="message" required maxlength="5000" rows="5" class="border border-line bg-transparent px-3 py-2"></textarea></label>
        <input name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
        <div><button type="submit" class="rounded-full bg-ink px-6 py-3 text-paper hover:bg-accent" @disabled($preview)>{{ $data['button_label'] ?: 'Enviar' }}</button></div>
    </form>
</section>
