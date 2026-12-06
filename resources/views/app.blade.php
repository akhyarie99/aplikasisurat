@php
    $orgName = 'E-Correspondence';
    $orgTagline = 'Sistem Manajemen Surat & Disposisi';
    $logoUrl = null;
    try {
        $orgName = (string) \App\Models\SystemSetting::getValue('org_name', $orgName) ?: $orgName;
        $orgTagline = (string) \App\Models\SystemSetting::getValue('org_tagline', $orgTagline);
        $logoFilename = \App\Models\SystemSetting::getValue('org_logo_filename');
        if ($logoFilename) {
            $logoUrl = url('/branding/logo/' . $logoFilename);
        }
    } catch (\Throwable) {
        // Fallback ke nilai default bila database belum siap
    }
    $pageTitle = $orgTagline !== '' ? "{$orgName} — {$orgTagline}" : $orgName;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app"></div>
</body>
</html>
