<?php
// setup.php — NexTrack Installer
// Ejecuta UNA SOLA VEZ para inicializar la base de datos.
// ELIMINA este archivo tras la instalación en producción.

define('ROOT_PATH', __DIR__);
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_CHARSET', 'utf8mb4');

$step    = (int)($_POST['step'] ?? $_GET['step'] ?? 1);
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 2) {
    $db_name     = trim($_POST['db_name']     ?? 'nextrack');
    $db_user     = trim($_POST['db_user']     ?? 'root');
    $db_pass     = $_POST['db_pass']          ?? '';
    $admin_email = trim($_POST['admin_email'] ?? '');
    $admin_pass  = $_POST['admin_pass']       ?? '';
    $app_nombre  = trim($_POST['app_nombre']  ?? 'NexTrack');
    $app_url     = rtrim(trim($_POST['app_url'] ?? ''), '/');

    if (!$admin_email || !$admin_pass || !$db_name) {
        $error = 'Todos los campos son obligatorios.';
    } else {
        try {
            // Conectar sin seleccionar BD
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=" . DB_CHARSET,
                $db_user, $db_pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            // Crear base de datos
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db_name`
                DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `$db_name`");

            // Ejecutar schema si existe
            $schema_path = __DIR__ . '/database/nextrack_schema.sql';
            if (file_exists($schema_path)) {
                $schema = file_get_contents($schema_path);
                $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
                // Separar y ejecutar sentencia a sentencia
                foreach (explode(';', $schema) as $q) {
                    $q = trim($q);
                    if ($q && !str_starts_with($q, '--') && !str_starts_with($q, '/*')) {
                        try { $pdo->exec($q . ';'); } catch (Exception $ex) {}
                    }
                }
                $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            }

            // Crear/actualizar usuario administrador
            $hash = password_hash($admin_pass, PASSWORD_BCRYPT, ['cost' => 12]);

            // Comprobar si ya existe un superadmin
            $check = $pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol_id IN (SELECT id FROM roles WHERE nivel=100) LIMIT 1");
            $hay_admin = $check && (int)$check->fetchColumn() > 0;

            if ($hay_admin) {
                $pdo->prepare("UPDATE usuarios SET email=?, password_hash=?, email_verified=1
                    WHERE id IN (SELECT u2.id FROM (SELECT u.id FROM usuarios u
                    INNER JOIN roles r ON r.id=u.rol_id WHERE r.nivel=100 LIMIT 1) AS u2)")
                   ->execute([$admin_email, $hash]);
            } else {
                // Insertar usuario admin básico si no hay ninguno
                $pdo->prepare("INSERT INTO usuarios
                    (nombre, apellidos, username, email, password_hash, email_verified, is_active, rol_id, created_at)
                    SELECT 'Super','Admin','admin',?,?,1,1,r.id,NOW()
                    FROM roles r WHERE r.nivel=100 LIMIT 1")
                   ->execute([$admin_email, $hash]);
            }

            // Guardar configuración general
            foreach ([
                'app_nombre' => $app_nombre,
                'app_url'    => $app_url,
            ] as $k => $v) {
                $pdo->prepare("INSERT INTO configuracion (clave,valor) VALUES(?,?)
                    ON DUPLICATE KEY UPDATE valor=?")
                   ->execute([$k, $v, $v]);
            }

            // Escribir config/db.php con las credenciales
            $db_php = "<?php\n"
                . "define('DB_HOST', '" . DB_HOST . "');\n"
                . "define('DB_PORT', '" . DB_PORT . "');\n"
                . "define('DB_NAME', '$db_name');\n"
                . "define('DB_USER', '$db_user');\n"
                . "define('DB_PASS', '$db_pass');\n"
                . "define('DB_CHARSET', 'utf8mb4');\n\n"
                . "function get_db(): PDO {\n"
                . "    static \$pdo = null;\n"
                . "    if (\$pdo === null) {\n"
                . "        \$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',\n"
                . "            DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);\n"
                . "        \$pdo = new PDO(\$dsn, DB_USER, DB_PASS, [\n"
                . "            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,\n"
                . "            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n"
                . "            PDO::ATTR_EMULATE_PREPARES   => false,\n"
                . "            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',\n"
                . "        ]);\n"
                . "    }\n"
                . "    return \$pdo;\n"
                . "}\n";

            file_put_contents(__DIR__ . '/config/db.php', $db_php);

            $step    = 3;
            $success = true;

        } catch (Exception $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Instalar NexTrack</title>
  <link rel="stylesheet" href="public/assets/css/nextrack.css">
  <style>
    body {
      min-height:100vh; display:flex; align-items:center;
      justify-content:center; padding:40px 20px;
    }
    body::before {
      content:''; position:fixed; inset:0;
      background:radial-gradient(ellipse 60% 50% at 30% 30%,rgba(99,102,241,.12) 0%,transparent 60%);
      pointer-events:none;
    }
    .setup-container { width:100%; max-width:560px; position:relative; z-index:1; }
    .setup-step { display:flex; align-items:center; gap:8px; font-size:.78rem; color:var(--text-muted); margin-bottom:24px; }
    .setup-step-item { display:flex; align-items:center; gap:6px; }
    .setup-step-num {
      width:22px; height:22px; border-radius:50%;
      background:var(--bg-active); display:flex; align-items:center;
      justify-content:center; font-size:.7rem; font-weight:700;
    }
    .setup-step-num.active { background:var(--accent); color:#fff; }
    .setup-step-num.done   { background:var(--success); color:#fff; }
    .req-row {
      display:flex; align-items:center; justify-content:space-between;
      padding:10px 14px; background:var(--bg-surface);
      border:1px solid var(--border); border-radius:var(--radius-sm);
    }
  </style>
</head>
<body>
<div class="setup-container">

  <!-- Logo -->
  <div style="text-align:center;margin-bottom:28px">
    <div style="display:inline-flex;align-items:center;justify-content:center;
      width:56px;height:56px;background:linear-gradient(135deg,#6366f1,#8b5cf6);
      border-radius:16px;margin-bottom:12px;box-shadow:0 8px 24px rgba(99,102,241,.4)">
      <svg width="28" height="28" viewBox="0 0 32 32" fill="none">
        <circle cx="16" cy="16" r="10" stroke="white" stroke-width="2.5" fill="none"/>
        <circle cx="16" cy="16" r="3.5" fill="white"/>
        <line x1="16" y1="3"    x2="16" y2="9.5"  stroke="white" stroke-width="2.5" stroke-linecap="round"/>
        <line x1="16" y1="22.5" x2="16" y2="29"   stroke="white" stroke-width="2.5" stroke-linecap="round"/>
        <line x1="3"  y1="16"   x2="9.5" y2="16"  stroke="white" stroke-width="2.5" stroke-linecap="round"/>
        <line x1="22.5" y1="16" x2="29"  y2="16"  stroke="white" stroke-width="2.5" stroke-linecap="round"/>
      </svg>
    </div>
    <h1 style="font-size:1.6rem;font-weight:800;letter-spacing:-.03em">
      Instalar <span style="color:var(--accent)">NexTrack</span>
    </h1>
    <p style="color:var(--text-secondary);font-size:.875rem;margin-top:4px">
      Asistente de configuración inicial
    </p>
  </div>

  <!-- Indicador de pasos -->
  <div class="setup-step" style="justify-content:center">
    <div class="setup-step-item">
      <div class="setup-step-num <?= $step >= 1 ? ($step > 1 ? 'done' : 'active') : '' ?>">1</div>
      <span>Bienvenida</span>
    </div>
    <div style="flex:1;height:1px;background:var(--border);max-width:40px"></div>
    <div class="setup-step-item">
      <div class="setup-step-num <?= $step >= 2 ? ($step > 2 ? 'done' : 'active') : '' ?>">2</div>
      <span>Configurar</span>
    </div>
    <div style="flex:1;height:1px;background:var(--border);max-width:40px"></div>
    <div class="setup-step-item">
      <div class="setup-step-num <?= $step >= 3 ? 'done' : '' ?>">3</div>
      <span>Listo</span>
    </div>
  </div>

  <div class="card" style="border-radius:var(--radius-xl);padding:32px">

    <?php if ($error): ?>
    <div class="alert alert-danger" style="margin-bottom:20px">❌ <?= h($error) ?></div>
    <?php endif; ?>

    <?php if ($step === 1): ?>
    <!-- ── PASO 1: Bienvenida + requisitos ─── -->
    <h2 style="font-size:1.1rem;font-weight:700;margin-bottom:6px">¡Bienvenido al instalador!</h2>
    <p style="color:var(--text-secondary);font-size:.875rem;margin-bottom:20px">
      Antes de continuar, verifica que se cumplen los requisitos mínimos del servidor:
    </p>

    <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:24px">
      <?php
      $config_w = is_writable(__DIR__ . '/config') || !is_dir(__DIR__ . '/config');
      $reqs = [
          ['PHP >= 8.1',               PHP_VERSION_ID >= 80100],
          ['Extensión PDO MySQL',       extension_loaded('pdo_mysql')],
          ['Extensión mbstring',        extension_loaded('mbstring')],
          ['Extensión json',            extension_loaded('json')],
          ['Extensión curl',            extension_loaded('curl')],
          ['config/ escribible',        $config_w],
          ['ZipArchive disponible',     class_exists('ZipArchive')],
      ];
      foreach ($reqs as [$label, $ok]):
      ?>
      <div class="req-row">
        <span style="font-size:.82rem"><?= h($label) ?></span>
        <span style="color:<?= $ok ? 'var(--success)' : 'var(--danger)' ?>;font-size:.9rem">
          <?= $ok ? '✅' : '❌' ?>
        </span>
      </div>
      <?php endforeach; ?>
    </div>

    <?php $all_ok = extension_loaded('pdo_mysql') && extension_loaded('mbstring') && PHP_VERSION_ID >= 80100; ?>
    <?php if ($all_ok): ?>
    <a href="?step=2" class="btn btn-primary" style="width:100%;justify-content:center">
      Continuar con la instalación →
    </a>
    <?php else: ?>
    <div class="alert alert-danger" style="margin-top:12px">
      ⚠️ Algunos requisitos no se cumplen. Revisa la configuración del servidor antes de continuar.
    </div>
    <?php endif; ?>

    <?php elseif ($step === 2): ?>
    <!-- ── PASO 2: Formulario de configuración ─── -->
    <h2 style="font-size:1.1rem;font-weight:700;margin-bottom:16px">Configuración de la instalación</h2>
    <form method="POST">
      <input type="hidden" name="step" value="2">

      <p style="font-size:.82rem;font-weight:600;color:var(--accent);margin-bottom:10px">
        Base de datos (MySQL)
      </p>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Nombre de la BD <span class="req">*</span></label>
          <input type="text" name="db_name" class="form-control" value="nextrack" required>
        </div>
        <div class="form-group">
          <label class="form-label">Usuario MySQL</label>
          <input type="text" name="db_user" class="form-control" value="root">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Contraseña MySQL</label>
        <input type="password" name="db_pass" class="form-control"
          placeholder="Vacío en XAMPP local / tu contraseña en Linux">
      </div>

      <div style="height:1px;background:var(--border);margin:20px 0"></div>
      <p style="font-size:.82rem;font-weight:600;color:var(--accent);margin-bottom:10px">
        Cuenta de administrador
      </p>
      <div class="form-group">
        <label class="form-label">Email del administrador <span class="req">*</span></label>
        <input type="email" name="admin_email" class="form-control" required placeholder="admin@ejemplo.com">
      </div>
      <div class="form-group">
        <label class="form-label">Contraseña del administrador <span class="req">*</span></label>
        <input type="password" name="admin_pass" class="form-control" required
          minlength="8" placeholder="Mín. 8 caracteres">
      </div>

      <div style="height:1px;background:var(--border);margin:20px 0"></div>
      <p style="font-size:.82rem;font-weight:600;color:var(--accent);margin-bottom:10px">
        Configuración general
      </p>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Nombre de la aplicación</label>
          <input type="text" name="app_nombre" class="form-control" value="NexTrack">
        </div>
        <div class="form-group">
          <label class="form-label">URL base</label>
          <input type="text" name="app_url" class="form-control"
            value="http://localhost/nextrack" placeholder="Sin / al final">
        </div>
      </div>

      <button type="submit" class="btn btn-primary"
        style="width:100%;justify-content:center;margin-top:8px">
        🚀 Instalar NexTrack
      </button>
    </form>

    <?php elseif ($step === 3): ?>
    <!-- ── PASO 3: Instalación completada ─── -->
    <div style="text-align:center;padding:16px 0">
      <div style="font-size:3.5rem;margin-bottom:16px">🎉</div>
      <h2 style="font-size:1.2rem;font-weight:700;margin-bottom:8px">
        ¡NexTrack instalado correctamente!
      </h2>
      <p style="color:var(--text-secondary);font-size:.875rem;margin-bottom:24px">
        La base de datos ha sido creada y configurada. Ya puedes iniciar sesión.
      </p>
      <div class="alert alert-warning" style="text-align:left;margin-bottom:20px">
        ⚠️ <strong>Importante:</strong> Elimina o renombra el archivo
        <code>setup.php</code> del servidor para evitar que alguien pueda
        volver a ejecutarlo y sobreescribir la configuración.
      </div>
      <a href="cuentas/login.php" class="btn btn-primary"
        style="width:100%;justify-content:center">
        Ir al login →
      </a>
    </div>
    <?php endif; ?>

  </div>
</div>

<?php
function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
</body>
</html>
