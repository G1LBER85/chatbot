<?php

require_once __DIR__ . '/login/php/inicio/auth.php';
/*
http://localhost/prueba/chatbot/panel/dashboard.php
*/
require_once __DIR__ . '/../conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$paginaActual = 'dashboard';

// Token de seguridad y mensaje del último respaldo
if (empty($_SESSION['csrf_respaldo'])) {
    $_SESSION['csrf_respaldo'] = bin2hex(random_bytes(16));
}
$flash = $_SESSION['respaldo_flash'] ?? null;
unset($_SESSION['respaldo_flash']);

// [CONSULTA: DASHBOARD] — Alimenta las 4 tarjetas de abajo
$totalAlumnos = $conn->query("SELECT COUNT(*) AS n FROM alumnos WHERE activo = 1")->fetch_assoc()['n'];
$totalConTutor = $conn->query("SELECT COUNT(*) AS n FROM alumnos WHERE tutor_chat_id IS NOT NULL")->fetch_assoc()['n'];
$totalSinTutor = $conn->query("SELECT COUNT(*) AS n FROM alumnos WHERE tutor_chat_id IS NULL")->fetch_assoc()['n'];
$totalRegistrosHoy = $conn->query("SELECT COUNT(*) AS n FROM registros WHERE DATE(fecha_hora) = CURDATE()")->fetch_assoc()['n'];

// Estadísticas
$mov = $conn->query("
    SELECT
        SUM(tipo = 'entrada') AS entradas,
        SUM(tipo = 'salida')  AS salidas
    FROM registros
    WHERE DATE(fecha_hora) = CURDATE()
")->fetch_assoc();

$entradasHoy = (int)($mov['entradas'] ?? 0);
$salidasHoy  = (int)($mov['salidas'] ?? 0);
$enPlantel   = max(0, $entradasHoy - $salidasHoy);
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard — Panel de Administrador ChecaBot</title>
  <link rel="stylesheet" href="css/panel.css">
  <style>
    .respaldo-card {
      background: #fff; border-radius: 10px; padding: 20px;
      box-shadow: 0 1px 4px rgba(0,0,0,.08); margin: 10px auto 30px; max-width: 760px;
    }
    .respaldo-card h2 { margin-top: 0; text-align: center; }
    .respaldo-card p { text-align: center; color: #5b6b7a; margin-top: 0; }
    .respaldo-botones { display: flex; flex-wrap: wrap; gap: 12px; justify-content: center; }
    .respaldo-botones form { margin: 0; }
    .btn-respaldo {
      padding: 11px 20px; border: none; border-radius: 6px; color: #fff;
      font-size: .95rem; font-weight: 600; cursor: pointer; transition: .2s;
    }
    .btn-respaldo:hover { transform: scale(1.05); }
    .btn-respaldo:disabled { opacity: .6; cursor: wait; transform: none; }
    .btn-drive    { background: #2B458A; }
    .btn-disco    { background: #2b3d4f; }
    .btn-descarga { background: #27ae60; }
    .respaldo-msg { padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-weight: 600; }
    .respaldo-ok  { background: #e3f6ea; color: #1e7a42; }
    .respaldo-err { background: #fdeaea; color: #b03a2e; }
  </style>
</head>
<body>

<div class="layout">

<?php include __DIR__ . '/../sidebar/sidebar.php'; ?>

  <main class="contenido">
    <!-- Encabezado con clase modificada -->
    <div class="panel-header">
      <div>
        <h1>Dashboard</h1>
        <p>Resumen general del sistema</p>
      </div>
    </div>

    <h2 style="text-align: center;">Alumnos</h2>
    <div class="stat-grid">
      <div class="stat-card">
        <div class="valor"><?= $totalAlumnos ?></div>
        <div class="etiqueta">Total alumnos</div>
      </div>
      <div class="stat-card">
        <div class="valor"><?= $entradasHoy ?></div>
        <div class="etiqueta">Entradas hoy</div>
      </div>
      <div class="stat-card">
        <div class="valor"><?= $salidasHoy ?></div>
        <div class="etiqueta">Salidas hoy</div>
      </div>
    </div>

    <div class="stat-grid">
      <div class="stat-card">
        <div class="valor"><?= $enPlantel ?></div>
        <div class="etiqueta">En el plantel</div>
      </div>
    </div>

    <h2 style="text-align: center;">Tutores</h2>
    <div class="stat-grid">
      <div class="stat-card">
        <div class="valor"><?= $totalConTutor ?></div>
        <div class="etiqueta">Tutores registrados</div>
      </div>
      <div class="stat-card">
        <div class="valor"><?= $totalSinTutor ?></div>
        <div class="etiqueta">Tutores pendientes</div>
      </div>
    </div>

    <!-- RESPALDO DE BASE DE DATOS -->
    <div class="respaldo-card">
      <h2>💾 Respaldo de la base de datos</h2>
      <p>Cada botón genera un respaldo nuevo y lo guarda en una carpeta con la fecha de hoy.</p>

      <?php if ($flash): ?>
        <div class="respaldo-msg <?= $flash['ok'] ? 'respaldo-ok' : 'respaldo-err' ?>">
          <?= $flash['ok'] ? '✅' : '⚠️' ?> <?= htmlspecialchars($flash['msg']) ?>
        </div>
      <?php endif; ?>

      <div class="respaldo-botones">
        <?php
        $botones = [
            ['drive',     'btn-drive',    '☁️ Subir a carpeta de Drive'],
            ['disco',     'btn-disco',    '🖴 Guardar en disco duro'],
            ['descargar', 'btn-descarga', '⬇️ Descargar respaldo'],
        ];
        foreach ($botones as [$accion, $clase, $texto]): ?>
          <form method="post" action="respaldo.php" class="form-respaldo" data-accion="<?= $accion ?>">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_respaldo']) ?>">
            <input type="hidden" name="accion" value="<?= $accion ?>">
            <button type="submit" class="btn-respaldo <?= $clase ?>"><?= $texto ?></button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
  </main>

</div>

<script>
document.querySelectorAll('.form-respaldo').forEach(form => {
  form.addEventListener('submit', () => {
    const botones = document.querySelectorAll('.btn-respaldo');
    botones.forEach(b => { b.disabled = true; });
    form.querySelector('button').textContent = '⏳ Respaldando...';

    // La descarga no recarga la página, así que se vuelven a habilitar los botones
    if (form.dataset.accion === 'descargar') {
      setTimeout(() => {
        botones.forEach(b => { b.disabled = false; });
        form.querySelector('button').textContent = '⬇️ Descargar respaldo';
      }, 5000);
    }
  });
});
</script>

</body>
</html>