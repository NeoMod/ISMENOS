<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>ISMENOS Login</title>
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { min-height: 100dvh; margin: 0; display: grid; place-items: center; box-sizing: border-box; padding: max(16px, env(safe-area-inset-top)) 16px max(16px, env(safe-area-inset-bottom)); background: #f8fafc; color: #0f172a; overflow-x: hidden; }
        main { width: min(420px, 100%); max-height: calc(100dvh - 32px); overflow: auto; background: white; border-radius: 16px; padding: 24px; box-shadow: 0 12px 40px rgba(15, 23, 42, .12); }
        h1 { margin: 0 0 8px; font-size: 28px; }
        p { margin: 0 0 16px; color: #475569; }
        label { display: block; margin-bottom: 14px; font-weight: 600; }
        input { width: 100%; box-sizing: border-box; margin-top: 6px; min-height: 48px; border-radius: 10px; border: 1px solid #cbd5e1; padding: 0 14px; font: inherit; }
        .remember { display: flex; align-items: center; gap: 10px; min-height: 44px; }
        .remember input { width: 20px; height: 20px; min-height: 0; margin: 0; accent-color: #2563eb; }
        button { width: 100%; min-height: 50px; border: 0; border-radius: 10px; background: #0f172a; color: white; font: inherit; font-weight: 700; }
        .error { margin-bottom: 16px; padding: 12px 14px; border-radius: 10px; background: #fef2f2; color: #991b1b; font-weight: 600; }
        .hint { margin-top: 16px; padding: 12px 14px; border-radius: 10px; background: #fff7ed; color: #9a3412; font-size: 14px; }
        @media (max-height: 720px) {
            body { place-items: start center; }
        }
        @media (prefers-color-scheme: dark) {
            body { background: #020617; color: #f8fafc; }
            main { background: #0f172a; box-shadow: none; }
            p { color: #cbd5e1; }
            input { border-color: #334155; background: #020617; color: #f8fafc; }
            button { background: #2563eb; }
            .error { background: #450a0a; color: #fecaca; }
            .hint { background: #431407; color: #fdba74; }
        }
    </style>
</head>
<body>
<main>
    <h1>ISMENOS</h1>
    <p>Sign in to track your water.</p>

    <?php if (! empty($error)): ?>
        <div class="error"><?= esc($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/login">
        <?= csrf_field() ?>
        <label>
            Login name
            <input type="text" name="login_name" value="<?= esc($loginName ?? '') ?>" autocomplete="username" required>
        </label>
        <label>
            Password
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <label class="remember">
            <input type="checkbox" name="remember" value="1"<?= ($remember ?? false) ? ' checked' : '' ?>>
            Remember me for <?= \App\Services\AuthService::REMEMBER_DAYS ?> days
        </label>
        <button type="submit">Log in</button>
    </form>

    <?php if (! ($adminConfigured ?? false)): ?>
        <div class="hint">
            Admin not configured yet. Set `ISMENOS_ADMIN_USERNAME` plus `ISMENOS_ADMIN_PASSWORD` or `ISMENOS_ADMIN_PASSWORD_HASH`, then retry login.
        </div>
    <?php endif; ?>
</main>
</body>
</html>
