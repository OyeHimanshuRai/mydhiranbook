{{-- Renders when the app is unhealthy: static = no auth or session lookups. --}}
@include('errors._layout', ['code' => 500, 'static' => true, 'title' => 'Something went wrong on our side', 'text' => 'This is not your fault, and we have been told about it. Please try again in a few minutes.'])
