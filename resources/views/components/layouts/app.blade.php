{{--
  Default Livewire full-page layout (config/livewire.php).
  Product UI lives in Filament panels — this is only for rare Route::get(..., Component::class)
  outside panels. Not Flux; do not add starter-kit chrome here.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name', 'TheraLink') }}</title>
</head>
<body>
    {{ $slot }}
</body>
</html>
