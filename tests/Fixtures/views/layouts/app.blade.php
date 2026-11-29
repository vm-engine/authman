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
    <x-authman::impersonation-banner />
    @fluxScripts
</body>

</html>
