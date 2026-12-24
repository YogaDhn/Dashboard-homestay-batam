<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

// Kredensial akun yang sudah terdaftar di tabel `users`
$demoUsername = 'admin';
$demoPassword = 'Admin123!';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login — ERP Homestay</title>
  <style>
    :root {
      --bg-canvas: #eef3f8;
      --bg-mesh:
        radial-gradient(at 15% 15%, rgba(14, 165, 233, 0.14) 0px, transparent 50%),
        radial-gradient(at 85% 20%, rgba(15, 118, 110, 0.12) 0px, transparent 50%),
        linear-gradient(180deg, #f8fafc 0%, #eef3f8 100%);
      --surface: #ffffff;
      --surface-subtle: #f8fafc;
      --ink-primary: #0f172a;
      --ink-secondary: #475569;
      --ink-muted: #64748b;
      --line-soft: #e2e8f0;
      --line-strong: #cbd5e1;
      --accent: #0284c7;
      --accent-hover: #0369a1;
      --accent-soft: rgba(2, 132, 199, 0.12);
      --accent-ring: rgba(2, 132, 199, 0.18);
      --danger-bg: #fef2f2;
      --danger-ink: #b91c1c;
      --danger-line: #fecaca;
    }

    * {
      box-sizing: border-box;
    }

    body {
      font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background: var(--bg-canvas);
      background-image: var(--bg-mesh);
      color: var(--ink-primary);
      display: flex;
      min-height: 100vh;
      align-items: center;
      justify-content: center;
      margin: 0;
      padding: 20px;
      -webkit-font-smoothing: antialiased;
    }

    .card {
      position: relative;
      overflow: hidden;
      background: var(--surface);
      width: 100%;
      max-width: 416px;
      padding: 32px 28px 28px;
      border-radius: 18px;
      border: 1px solid var(--line-soft);
      box-shadow:
        0 20px 40px -15px rgba(15, 23, 42, 0.1),
        0 4px 12px -4px rgba(15, 23, 42, 0.04);
    }

    .card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 4px;
      background: linear-gradient(90deg, #0284c7 0%, #0d9488 100%);
    }

    .badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 10px;
      margin-bottom: 12px;
      border-radius: 999px;
      background: var(--accent-soft);
      color: var(--accent-hover);
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.03em;
      text-transform: uppercase;
    }

    h1 {
      font-size: 1.45rem;
      font-weight: 700;
      letter-spacing: -0.025em;
      margin: 0 0 6px;
      color: var(--ink-primary);
    }

    p.sub {
      font-size: 0.875rem;
      line-height: 1.55;
      color: var(--ink-secondary);
      margin: 0 0 22px;
    }

    label {
      display: block;
      font-size: 0.84rem;
      font-weight: 600;
      margin-bottom: 6px;
      color: var(--ink-primary);
    }

    input {
      width: 100%;
      padding: 11px 14px;
      background-color: var(--surface-subtle);
      border: 1px solid var(--line-strong);
      border-radius: 10px;
      font-size: 0.925rem;
      color: var(--ink-primary);
      margin-bottom: 16px;
      transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
    }

    input::placeholder {
      color: var(--ink-muted);
    }

    input:hover {
      border-color: #94a3b8;
    }

    input:focus {
      outline: none;
      background-color: var(--surface);
      border-color: var(--accent);
      box-shadow: 0 0 0 3px var(--accent-ring);
    }

    button {
      width: 100%;
      padding: 12px 16px;
      margin-top: 4px;
      border: 0;
      border-radius: 10px;
      background: linear-gradient(135deg, var(--accent) 0%, var(--accent-hover) 100%);
      color: #ffffff;
      font-size: 0.95rem;
      font-weight: 600;
      letter-spacing: 0.01em;
      cursor: pointer;
      transition: filter 0.18s ease, transform 0.12s ease, box-shadow 0.18s ease;
      box-shadow: 0 8px 18px -6px rgba(2, 132, 199, 0.45);
    }

    button:hover:not(:disabled) {
      filter: brightness(1.05);
      box-shadow: 0 10px 22px -6px rgba(2, 132, 199, 0.55);
    }

    button:active:not(:disabled) {
      transform: translateY(1px);
    }

    button:disabled {
      opacity: 0.65;
      cursor: not-allowed;
      box-shadow: none;
    }

    .alert {
      display: none;
      padding: 11px 14px;
      border-radius: 10px;
      background: var(--danger-bg);
      color: var(--danger-ink);
      border: 1px solid var(--danger-line);
      font-size: 0.85rem;
      font-weight: 500;
      line-height: 1.45;
      margin-bottom: 18px;
    }

    .demo-box {
      margin-top: 18px;
      padding: 12px 14px;
      border-radius: 10px;
      background: var(--surface-subtle);
      border: 1px dashed var(--line-strong);
      font-size: 0.82rem;
      line-height: 1.55;
      color: var(--ink-secondary);
    }

    .demo-title {
      font-weight: 700;
      color: var(--ink-primary);
      margin-bottom: 4px;
    }

    code {
      padding: 2px 6px;
      border-radius: 6px;
      background: #e2e8f0;
      color: var(--ink-primary);
      font-size: 0.8rem;
    }

    @media (max-width: 440px) {
      .card {
        padding: 26px 20px 22px;
        border-radius: 16px;
      }
    }
  </style>
</head>
<body>
  <div class="card">
    <span class="badge">ERP Homestay</span>
    <h1>Masuk ERP Homestay</h1>
    <p class="sub">Gunakan akun staf atau administrator terdaftar.</p>

    <div id="alertBox" class="alert"></div>

    <form id="loginForm">
      <label for="username">Username</label>
      <input
        id="username"
        name="username"
        type="text"
        value="<?= htmlspecialchars($demoUsername, ENT_QUOTES, 'UTF-8') ?>"
        autocomplete="username"
        required
      />

      <label for="password">Password</label>
      <input
        id="password"
        name="password"
        type="password"
        value="<?= htmlspecialchars($demoPassword, ENT_QUOTES, 'UTF-8') ?>"
        autocomplete="current-password"
        required
      />

      <button id="submitBtn" type="submit">Masuk</button>
    </form>

    <div class="demo-box">
      <div class="demo-title">Akun Demo </div>
      <div>Username: <code><?= htmlspecialchars($demoUsername, ENT_QUOTES, 'UTF-8') ?></code></div>
      <div>Password: <code><?= htmlspecialchars($demoPassword, ENT_QUOTES, 'UTF-8') ?></code></div>
    </div>
  </div>

  <script>
    const form = document.getElementById('loginForm');
    const alertBox = document.getElementById('alertBox');
    const submitBtn = document.getElementById('submitBtn');

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      alertBox.style.display = 'none';
      submitBtn.disabled = true;
      submitBtn.textContent = 'Memproses...';

      try {
        const res = await fetch('api/login.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            username: form.username.value.trim(),
            password: form.password.value,
          }),
        });
        const data = await res.json();

        if (!res.ok || !data.ok) {
          alertBox.textContent = data.message || 'Login gagal.';
          alertBox.style.display = 'block';
          submitBtn.disabled = false;
          submitBtn.textContent = 'Masuk';
          return;
        }

        window.location.href = 'index.php';
      } catch (err) {
        alertBox.textContent = 'Gagal terhubung ke server.';
        alertBox.style.display = 'block';
        submitBtn.disabled = false;
        submitBtn.textContent = 'Masuk';
      }
    });
  </script>
</body>
</html>