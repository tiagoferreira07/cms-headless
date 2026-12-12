{{-- Texto. Variables: $data (title, body, align). body is HTML already cleaned on save. --}}
<section @class(['py-12 max-w-3xl', 'mx-auto text-center' => $data['align'] === 'centro'])>
    @if ($data['title'])<h2 class="mb-6 font-serif text-3xl tracking-tight">{{ $data['title'] }}</h2>@endif
    <div class="prose space-y-4 text-lg leading-relaxed">{!! $data['body'] !!}</div>
</section>
