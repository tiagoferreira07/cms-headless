{{-- Texto. Variables: $data (title, body, align). body is HTML already cleaned on save. --}}
<section @class(['max-w-3xl py-section', 'mx-auto text-center' => $data['align'] === 'centro'])>
    @if ($data['title'])<h2 class="mb-5 font-serif text-title tracking-tight">{{ $data['title'] }}</h2>@endif
    <div class="rich-text text-lead">{!! $data['body'] !!}</div>
</section>
