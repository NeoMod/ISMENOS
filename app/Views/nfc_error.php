<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ISmenos NFC error</title>
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { min-height: 100vh; margin: 0; display: grid; place-items: center; padding: 24px; background: #fff7ed; color: #7c2d12; }
        a { color: inherit; font-weight: 700; }
    </style>
</head>
<body>
<main>
    <h1>NFC action failed</h1>
    <p><?= esc($message) ?></p>
    <a href="<?= esc($dashboard) ?>">Open dashboard</a>
</main>
</body>
</html>
