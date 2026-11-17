<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>{{ $title ?? '' }}</title>@fluxAppearance
</head>

<body>
    {{ $slot }}
    <flux:toast />
    <x-ui::confirm-dialog />
    @fluxScripts
</body>

</html>
