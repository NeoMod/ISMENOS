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
        button, a { display: block; width: 100%; box-sizing: border-box; min-height: 52px; border-radius: 8px; border: 0; font: inherit; font-weight: 700; text-align: center; text-decoration: none; line-height: 52px; }
        button { background: #dc2626; color: white; margin-bottom: 12px; }
        a { background: #0f172a; color: white; }
        @media (prefers-color-scheme: dark) { body { background: #020617; color: #f8fafc; } a { background: #2563eb; } }
    </style>
</head>
<body>
<main>
    <h1>Logged</h1>
    <div class="amount"><?= esc($event['volume_ml']) ?> ml</div>
    <button id="undo" type="button">Undo</button>
    <a href="<?= esc($dashboard) ?>">Dashboard</a>
</main>
<script>
if (navigator.vibrate) navigator.vibrate(60);
document.getElementById('undo').addEventListener('click', async () => {
    const button = document.getElementById('undo');
    button.disabled = true;
    button.textContent = 'Undoing...';
    const response = await fetch('/api/intake/<?= esc($event['id'], 'js') ?>/undo', { method: 'POST', headers: { 'Accept': 'application/json' } });
    button.textContent = response.ok ? 'Undone' : 'Undo failed';
});
</script>
</body>
</html>
