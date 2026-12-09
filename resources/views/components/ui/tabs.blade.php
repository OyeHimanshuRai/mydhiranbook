{{-- Tabs as links: :items is [['label' => 'Active', 'href' => '/x', 'on' => true], ...]. The indicator slides under the active tab. --}}
@props(['items', 'label' => 'Sections'])
<nav {{ $attributes->class('kc-tabs') }} aria-label="{{ $label }}">
    @foreach($items as $item)
        <a class="kc-tab {{ ($item['on'] ?? false) ? 'is-on' : '' }}" href="{{ $item['href'] }}" @if($item['on'] ?? false) aria-current="page" @endif>{{ $item['label'] }}</a>
    @endforeach
</nav>
