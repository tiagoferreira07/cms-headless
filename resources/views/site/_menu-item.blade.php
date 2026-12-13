{{-- One menu item ({label, url, open_in_new_tab, children}) and its sub-items. Items with no URL show as text. --}}
<li>
    @if ($item['url'])
        <a href="{{ $item['url'] }}" class="hover:text-accent" @if ($item['open_in_new_tab']) target="_blank" rel="noopener" @endif>{{ $item['label'] }}</a>
    @else
        <span>{{ $item['label'] }}</span>
    @endif
    @if ($item['children'])
        <ul class="mt-2 space-y-1 pl-4">
            @foreach ($item['children'] as $child)
                @include('site._menu-item', ['item' => $child])
            @endforeach
        </ul>
    @endif
</li>
