{{-- Renders in maintenance mode: static = no auth or session lookups. --}}
@include('errors._layout', ['code' => 503, 'static' => true, 'title' => 'We are updating MyDhiranBook', 'text' => 'We will be back in a few minutes. Please try again shortly.'])
