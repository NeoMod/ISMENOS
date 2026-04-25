<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ISmenos logged</title>
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { min-height: 100vh; margin: 0; display: grid; place-items: center; background: #0f172a; color: #e0f2fe; }
        main { text-align: center; padding: 32px; }
        .amount { font-size: clamp(48px, 18vw, 88px); font-weight: 800; line-height: 1; }
        .label { margin-top: 12px; font-size: 18px; opacity: .8; }
    </style>
</head>
<body>
<main>
    <div class="amount"><?= esc($event['volume_ml']) ?> ml</div>
    <div class="label">Logged</div>
</main>
<script>
if (navigator.vibrate) navigator.vibrate([40, 40, 40]);
try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.frequency.value = 880;
    gain.gain.value = 0.03;
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    setTimeout(() => { osc.stop(); ctx.close(); }, 120);
} catch (error) {}
setTimeout(() => window.location.replace("<?= esc($dashboard, 'js') ?>"), 900);
</script>
</body>
</html>
