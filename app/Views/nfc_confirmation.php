<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ISmenos confirmation</title>
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { min-height: 100vh; margin: 0; display: grid; place-items: center; background: #f8fafc; color: #0f172a; }
        main { width: min(420px, calc(100vw - 32px)); }
        h1 { margin: 0 0 8px; font-size: 22px; }
        .amount { font-size: 56px; font-weight: 800; margin-bottom: 24px; }
        a { display: block; width: 100%; box-sizing: border-box; min-height: 52px; border-radius: 8px; border: 0; font: inherit; font-weight: 700; text-align: center; text-decoration: none; line-height: 52px; }
        a { background: #0f172a; color: white; }
        @media (prefers-color-scheme: dark) { body { background: #020617; color: #f8fafc; } a { background: #2563eb; } }
    </style>
</head>
<body>
<main>
    <h1>Logged</h1>
    <div class="amount"><?= esc($event['volume_ml']) ?> ml</div>
    <a href="<?= esc($dashboard) ?>">Dashboard</a>
</main>
<script>
if (navigator.vibrate) navigator.vibrate(60);
</script>
</body>
</html>
