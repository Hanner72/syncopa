<?php
// includes/login_kopf.php
// Gemeinsamer Kopf der öffentlichen Anmeldeseiten (login.php, registrieren.php). Erwartet optional $seitenTitel.
?>
<!DOCTYPE html>
<html lang="de" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($seitenTitel ?? 'Login'); ?> - <?php echo APP_NAME; ?></title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="manifest" href="manifest.json">
    <link rel="apple-touch-icon" href="assets/icon-192.png">
    <meta name="theme-color" content="#4471A3">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        *{font-family:'Inter',system-ui,sans-serif}
        [data-theme="light"]{--bg:#0f172a;--card:#fff;--text:#1e293b;--muted:#64748b;--border:#e2e8f0;--input:#fff}
        [data-theme="dark"]{--bg:#020617;--card:#1e293b;--text:#f1f5f9;--muted:#94a3b8;--border:#334155;--input:#0f172a}
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--bg);padding:12px}
        .card{max-width:340px;width:100%;background:var(--card);border-radius:10px;box-shadow:0 20px 40px rgba(0,0,0,.3);border:none}
        .card-header{padding:20px 16px 12px;text-align:center;border:none;background:none}
        .logo{width:180px;height:auto;margin-bottom:8px}
        h1{font-size:16px;font-weight:600;color:var(--text);margin:0}
        .sub{font-size:11px;color:var(--muted)}
        .card-body{padding:0 16px 20px}
        label{font-size:10px;font-weight:500;color:var(--muted);margin-bottom:3px}
        .form-control{font-size:11px;padding:7px 9px;border-radius:5px;border:1px solid var(--border);background:var(--input);color:var(--text)}
        .form-control:focus{border-color:#6366f1;box-shadow:0 0 0 2px rgba(99,102,241,.1);background:var(--input);color:var(--text)}
        .input-group-text{font-size:11px;padding:7px 9px;background:var(--input);border-color:var(--border);color:var(--muted)}
        .btn-primary{width:100%;padding:9px;background:linear-gradient(135deg,#6366f1,#4f46e5);border:none;border-radius:5px;font-size:11px;font-weight:600}
        .btn-primary:hover{background:linear-gradient(135deg,#4f46e5,#4338ca)}
        .btn-google{width:100%;padding:9px;background:var(--input);border:1px solid var(--border);border-radius:5px;font-size:11px;font-weight:500;color:var(--text)}
        .btn-google:hover{background:var(--border);color:var(--text)}
        .divider{display:flex;align-items:center;gap:8px;margin:12px 0;font-size:10px;color:var(--muted)}
        .divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--border)}
        .alert{font-size:10px;padding:7px 9px;border-radius:5px;border:none;margin-bottom:10px}
        .link-klein{font-size:10px;color:var(--muted);text-align:center;margin-top:12px}
        .link-klein a{color:#6366f1;text-decoration:none}
        .hp-feld{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
        .footer{text-align:center;padding-top:10px;border-top:1px solid var(--border);font-size:9px;color:var(--muted)}
        .theme-btn{position:fixed;top:10px;right:10px;width:28px;height:28px;border-radius:5px;background:rgba(255,255,255,.1);border:none;color:#94a3b8;font-size:12px;cursor:pointer}
        .theme-btn:hover{background:rgba(255,255,255,.15);color:#fff}
    </style>
</head>
<body>
    <button class="theme-btn" id="themeToggle"><i class="bi bi-moon"></i></button>
    
