{{-- Texto. Variables: $data (title, body, align). body is HTML already cleaned on save. A readable column, at the left or centred. --}}
<section class="site-container">
    <div @class(['max-w-[44rem]', 'mx-auto text-center' => $data['align'] === 'centro'])>
        @if ($data['title'])<h2 class="mb-5 font-display text-title font-semibold text-ink md:mb-6">{{ $data['title'] }}</h2>@endif
        <div class="rich-text text-lead text-body">{!! $data['body'] !!}</div>
    </div>
</section>
