{{-- Skeleton block: reserve the final size so nothing jumps. height in CSS length, width in %, control = the height of an md control. --}}
@props(['control' => false, 'width' => '100%', 'height' => null])
<span {{ $attributes->class(['kc-skel', 'kc-skel--control' => $control]) }} style="width: {{ $width }}; @if($height) min-height: {{ $height }}; @endif" aria-hidden="true"></span>
