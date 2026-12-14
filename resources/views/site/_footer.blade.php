{{--
    The site's footer in one of three layouts ($appearance['footer'], App\Support\Appearance):
      "simples"  one line: the name, the "rodape" menu, the copyright;
      "colunas"  name, short sentence and social icons, then the menu, contacts and opening hours in columns;
      "grande"   the call to contact (only when its title is set), the columns, and the name in huge type.
    Light or dark (data-dark). show_menu, show_contacts, show_hours, show_social and show_back_to_top hide parts;
    contacts, hours and social links come from Definições. Styles in resources/css/site/footer.css.
    Variables from the layout: $site, $settings, $appearance, $footerItems, $isCurrent.
--}}
@php
    $footer = $appearance['footer'];
    $layout = $footer['layout'];
    $showMenu = $footer['show_menu'] && $footerItems;
    $contacts = $footer['show_contacts'];
    $email = $contacts ? $settings['email'] : null;
    $phone = $contacts ? $settings['phone'] : null;
    $address = $contacts ? $settings['address'] : null;
    $mapUrl = $contacts ? $settings['map_url'] : null;
    $hours = $footer['show_hours'] ? $settings['opening_hours'] : null;
    $social = $footer['show_social']
        ? array_filter(['Instagram' => $settings['instagram'], 'Facebook' => $settings['facebook'], 'LinkedIn' => $settings['linkedin'], 'YouTube' => $settings['youtube']])
        : [];
    $cta = $layout === 'grande' ? $footer['cta'] : null;
    $ctaEmail = $cta ? $email : null;
    $linkClass = 'inline-flex min-h-11 items-center text-(--ft-fg) hover:text-(--ft-fg-hover)';
    $headingClass = 'mb-1 text-[13px] font-medium text-(--ft-muted)';
@endphp
<footer class="site-footer text-[15px] leading-normal" data-footer-layout="{{ $layout }}" @if ($footer['dark']) data-dark @endif>
    @if ($layout === 'simples')
        <div class="site-container flex flex-col items-start gap-x-10 gap-y-3 py-7 md:flex-row md:flex-wrap md:items-center md:justify-between">
            <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center font-display text-lg font-semibold tracking-[-0.025em] text-(--ft-fg) hover:text-(--ft-fg-hover)">{{ $site->name }}</a>
            @if ($showMenu)
                <nav aria-label="Rodapé">
                    <ul class="flex flex-wrap gap-x-7">
                        @foreach ($footerItems as $item)
                            @include('site._menu-item', ['item' => $item, 'depth' => 0, 'place' => 'rodape'])
                        @endforeach
                    </ul>
                </nav>
            @endif
            <div class="flex flex-wrap items-center gap-x-6 text-[13px] text-(--ft-muted)">
                <p>© {{ date('Y') }} {{ $site->name }}</p>
                @if ($footer['show_back_to_top'])
                    <a href="#topo" class="inline-flex min-h-11 items-center hover:text-(--ft-fg)">Voltar ao topo<span aria-hidden="true">&nbsp;↑</span></a>
                @endif
            </div>
        </div>
    @else
        <div @class(['site-container', 'pt-12 pb-6 lg:pt-18' => $layout === 'colunas', 'pt-16 lg:pt-28' => $layout === 'grande'])>
            @if ($cta)
                <div class="flex flex-wrap items-end justify-between gap-x-16 gap-y-8">
                    <h2 class="max-w-[11ch] font-display text-statement font-semibold">{{ $cta['title'] }}</h2>
                    <div class="flex max-w-95 flex-col items-start gap-5">
                        @if ($cta['text'])<p class="text-[17px] text-(--ft-soft)">{{ $cta['text'] }}</p>@endif
                        @if ($cta['button'])
                            <a href="{{ $cta['button']['url'] }}" class="inline-flex h-12 items-center justify-center rounded-button bg-(--ft-btn-bg) px-[22px] font-medium text-(--ft-btn-fg) hover:opacity-85">{{ $cta['button']['label'] }}</a>
                        @endif
                        @if ($ctaEmail)
                            <a href="mailto:{{ $ctaEmail }}" class="inline-flex min-h-11 items-center text-xl break-all text-(--ft-fg) underline decoration-1 underline-offset-[5px] hover:decoration-2">{{ $ctaEmail }}</a>
                        @endif
                    </div>
                </div>
            @endif

            <div @class([
                'grid gap-x-8 gap-y-10',
                'grid-cols-[repeat(auto-fit,minmax(12.5rem,1fr))]' => $layout === 'colunas',
                'grid-cols-[repeat(auto-fit,minmax(10.625rem,1fr))]' => $layout === 'grande',
                'mt-14 border-t border-(--ft-line) pt-7 lg:mt-24' => $cta,
            ])>
                @if ($layout === 'colunas')
                    <div class="flex flex-col gap-3">
                        <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center self-start font-display text-xl font-semibold tracking-[-0.025em] text-(--ft-fg) hover:text-(--ft-fg-hover)">{{ $site->name }}</a>
                        @if ($settings['tagline'])<p class="max-w-65 text-(--ft-soft)">{{ $settings['tagline'] }}</p>@endif
                        @if ($social)
                            <ul class="mt-1 flex flex-wrap gap-2">
                                @foreach ($social as $network => $link)
                                    <li>
                                        <a href="{{ $link }}" class="inline-flex size-11 items-center justify-center rounded-full border border-(--ft-line) text-(--ft-fg) hover:border-(--ft-fg)" rel="noopener" aria-label="{{ $network }}">
                                            @include('site._social-icon', ['network' => $network])
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @if ($showMenu)
                    <div>
                        <h2 class="{{ $headingClass }}">Páginas</h2>
                        <nav aria-label="Rodapé">
                            <ul>
                                @foreach ($footerItems as $item)
                                    @include('site._menu-item', ['item' => $item, 'depth' => 0, 'place' => 'rodape'])
                                @endforeach
                            </ul>
                        </nav>
                    </div>
                @endif

                @if (($email && ! $ctaEmail) || $phone || $address || $mapUrl)
                    <div>
                        <h2 class="{{ $headingClass }}">{{ $ctaEmail && $address ? 'Visite-nos' : 'Contactos' }}</h2>
                        <ul>
                            @if ($email && ! $ctaEmail)<li><a href="mailto:{{ $email }}" class="{{ $linkClass }} break-all">{{ $email }}</a></li>@endif
                            @if ($phone)<li><a href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" class="{{ $linkClass }}">{{ $phone }}</a></li>@endif
                            @if ($address)<li class="py-2.5 whitespace-pre-line text-(--ft-soft)">{{ $address }}</li>@endif
                            @if ($mapUrl)<li><a href="{{ $mapUrl }}" class="{{ $linkClass }}" target="_blank" rel="noopener">Ver no mapa<span class="sr-only"> (abre noutra janela)</span></a></li>@endif
                        </ul>
                    </div>
                @endif

                @if ($hours)
                    <div>
                        <h2 class="{{ $headingClass }}">Horário</h2>
                        <p class="pt-2.5 whitespace-pre-line text-(--ft-soft)">{{ $hours }}</p>
                    </div>
                @endif

                @if ($layout === 'grande' && $social)
                    <div>
                        <h2 class="{{ $headingClass }}">Redes</h2>
                        <ul>
                            @foreach ($social as $network => $link)
                                <li><a href="{{ $link }}" class="{{ $linkClass }}" rel="noopener">{{ $network }}<span class="ml-1" aria-hidden="true">↗</span></a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <div @class([
                'flex flex-wrap items-center justify-between gap-x-6 text-[13px] text-(--ft-muted)',
                'mt-14 border-t border-(--ft-line) pt-3' => $layout === 'colunas',
                'mt-10' => $layout === 'grande',
            ])>
                <p class="py-3">© {{ date('Y') }} {{ $site->name }}</p>
                @if ($footer['show_back_to_top'])
                    <a href="#topo" class="inline-flex min-h-11 items-center hover:text-(--ft-fg)">Voltar ao topo<span aria-hidden="true">&nbsp;↑</span></a>
                @endif
            </div>

            @if ($layout === 'grande')
                <div class="@container -mb-[0.2em] mt-4" aria-hidden="true">
                    <p class="site-wordmark" style="--chars: {{ max(1, mb_strlen($site->name)) }}">{{ $site->name }}</p>
                </div>
            @endif
        </div>
    @endif
</footer>
