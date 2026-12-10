<?php

require_once __DIR__ . '/login/php/inicio/auth.php';
require_once __DIR__ . '/../conexion.php';

$paginaActual = 'plantel';

/* ============================================================
   CONFIGURACIÓN DE COLUMNAS (ajusta si tus nombres son distintos)
   ============================================================ */
$COL_ID_ALUMNO_EN_REGISTROS = 'alumno_id'; // columna en `registros` que apunta a alumnos.id
$COL_NOMBRE    = 'nombre';                 // columna en `alumnos` con el nombre
$COL_MATRICULA = 'codigo';                 // columna en `alumnos` con el código del alumno
$COL_GRADO     = 'grado';
$COL_GRUPO     = 'grupo';

/* ============================================================
   FILTROS (GET)
   ============================================================ */
$filtroGrado = trim($_GET['grado'] ?? '');
$filtroGrupo = trim($_GET['grupo'] ?? '');

// Opciones de los selects
$grados = [];
$res = $conn->query("SELECT DISTINCT $COL_GRADO AS v FROM alumnos WHERE activo = 1 AND $COL_GRADO IS NOT NULL AND $COL_GRADO <> '' ORDER BY $COL_GRADO");
while ($r = $res->fetch_assoc()) { $grados[] = $r['v']; }

$grupos = [];
$res = $conn->query("SELECT DISTINCT $COL_GRUPO AS v FROM alumnos WHERE activo = 1 AND $COL_GRUPO IS NOT NULL AND $COL_GRUPO <> '' ORDER BY $COL_GRUPO");
while ($r = $res->fetch_assoc()) { $grupos[] = $r['v']; }

/* ============================================================
   CONSULTA: último movimiento de HOY por alumno
   - tipo = 'entrada' → está dentro del plantel
   - tipo = 'salida'  → ya salió
   ============================================================ */
$sql = "
    SELECT
        a.id,
        a.$COL_NOMBRE    AS nombre,
        a.$COL_MATRICULA AS matricula,
        a.$COL_GRADO     AS grado,
        a.$COL_GRUPO     AS grupo,
        r.tipo           AS ultimo_tipo,
        r.fecha_hora     AS ultimo_movimiento,
        (
            SELECT MIN(r3.fecha_hora)
            FROM registros r3
            WHERE r3.$COL_ID_ALUMNO_EN_REGISTROS = a.id
              AND r3.tipo = 'entrada'
              AND DATE(r3.fecha_hora) = CURDATE()
        ) AS hora_entrada
    FROM alumnos a
    INNER JOIN registros r
            ON r.$COL_ID_ALUMNO_EN_REGISTROS = a.id
    WHERE a.activo = 1
      AND DATE(r.fecha_hora) = CURDATE()
      AND r.fecha_hora = (
            SELECT MAX(r2.fecha_hora)
            FROM registros r2
            WHERE r2.$COL_ID_ALUMNO_EN_REGISTROS = a.id
              AND DATE(r2.fecha_hora) = CURDATE()
      )
";

$tipos  = '';
$params = [];

if ($filtroGrado !== '') {
    $sql    .= " AND a.$COL_GRADO = ?";
    $tipos  .= 's';
    $params[] = $filtroGrado;
}
if ($filtroGrupo !== '') {
    $sql    .= " AND a.$COL_GRUPO = ?";
    $tipos  .= 's';
    $params[] = $filtroGrupo;
}

$sql .= " ORDER BY a.$COL_GRADO, a.$COL_GRUPO, a.$COL_NOMBRE";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die('Error en la consulta: ' . $conn->error);
}
if ($params) {
    $stmt->bind_param($tipos, ...$params);
}
$stmt->execute();
$resultado = $stmt->get_result();

$dentro = [];
$salieron = [];
while ($fila = $resultado->fetch_assoc()) {
    if ($fila['ultimo_tipo'] === 'entrada') {
        $dentro[] = $fila;
    } else {
        $salieron[] = $fila;
    }
}
$stmt->close();

function hora($fecha) {
    return $fecha ? date('H:i', strtotime($fecha)) : '—';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Alumnos en el plantel — Panel de Administrador ChecaBot</title>
  <link rel="stylesheet" href="css/panel.css">
  <style>
    .filtros {
      display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;
      background: #fff; padding: 16px; border-radius: 10px;
      box-shadow: 0 1px 4px rgba(0,0,0,.08); margin-bottom: 20px;
    }
    .filtros label { display: block; font-size: .85rem; font-weight: 600; margin-bottom: 4px; color: #2b3d4f; }
    .filtros select { padding: 8px 12px; border: 1px solid #c5ccd3; border-radius: 6px; min-width: 140px; font-size: .95rem; }
    .btn-filtrar, .btn-limpiar {
      padding: 9px 18px; border: none; border-radius: 6px; font-weight: 600;
      cursor: pointer; text-decoration: none; font-size: .95rem;
    }
    .btn-filtrar { background: #2B458A; color: #fff; }
    .btn-limpiar { background: #e5e8ec; color: #2b3d4f; }

    .seccion-titulo { display: flex; align-items: center; gap: 10px; margin: 28px 0 10px; }
    .badge { padding: 3px 12px; border-radius: 20px; font-size: .85rem; font-weight: 700; color: #fff; }
    .badge-verde { background: #2ecc71; }
    .badge-gris  { background: #7f8c9a; }

    .tabla-wrap { background: #fff; border-radius: 10px; box-shadow: 0 1px 4px rgba(0,0,0,.08); overflow-x: auto; }
    .tabla-plantel { width: 100%; border-collapse: collapse; }
    .tabla-plantel th {
      background: #2b3d4f; color: #fff; text-align: left;
      padding: 11px 14px; font-size: .88rem; white-space: nowrap;
    }
    .tabla-plantel td { padding: 10px 14px; border-bottom: 1px solid #edf0f3; font-size: .93rem; }
    .tabla-plantel tr:last-child td { border-bottom: none; }
    .tabla-plantel tr:hover td { background: #f6f8fa; }
    .vacio { padding: 22px; text-align: center; color: #7f8c9a; }
  </style>
</head>
<body>

<div class="layout">

<?php include __DIR__ . '/../sidebar/sidebar.php'; ?>

  <main class="contenido">
    <div class="panel-header">
      <div>
        <h1>Alumnos en el plantel</h1>
        <p>Movimientos de hoy, <?= date('d/m/Y') ?> — actualizado a las <?= date('H:i') ?></p>
      </div>
    </div>

    <!-- Resumen -->
    <div class="stat-grid">
      <div class="stat-card">
        <div class="valor"><?= count($dentro) ?></div>
        <div class="etiqueta">Dentro del plantel</div>
      </div>
      <div class="stat-card">
        <div class="valor"><?= count($salieron) ?></div>
        <div class="etiqueta">Ya salieron</div>
      </div>
    </div>

    <!-- Filtros -->
    <form method="get" class="filtros">
      <div>
        <label for="grado">Grado</label>
        <select name="grado" id="grado">
          <option value="">Todos</option>
          <?php foreach ($grados as $g): ?>
            <option value="<?= htmlspecialchars($g) ?>" <?= $filtroGrado === (string)$g ? 'selected' : '' ?>>
              <?= htmlspecialchars($g) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="grupo">Grupo</label>
        <select name="grupo" id="grupo">
          <option value="">Todos</option>
          <?php foreach ($grupos as $g): ?>
            <option value="<?= htmlspecialchars($g) ?>" <?= $filtroGrupo === (string)$g ? 'selected' : '' ?>>
              <?= htmlspecialchars($g) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-filtrar">🔍 Filtrar</button>
      <a href="plantel.php" class="btn-limpiar">Limpiar</a>
    </form>

    <!-- DENTRO DEL PLANTEL -->
    <div class="seccion-titulo">
      <h2>🟢 Dentro del plantel</h2>
      <span class="badge badge-verde"><?= count($dentro) ?></span>
    </div>
    <div class="tabla-wrap">
      <table class="tabla-plantel">
        <thead>
          <tr>
            <th>Código</th>
            <th>Nombre</th>
            <th>Grado</th>
            <th>Grupo</th>
            <th>Hora de entrada</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$dentro): ?>
            <tr><td colspan="5" class="vacio">No hay alumnos dentro del plantel con este filtro.</td></tr>
          <?php else: foreach ($dentro as $a): ?>
            <tr>
              <td><?= htmlspecialchars($a['matricula'] ?? '') ?></td>
              <td><?= htmlspecialchars($a['nombre']) ?></td>
              <td><?= htmlspecialchars($a['grado']) ?></td>
              <td><?= htmlspecialchars($a['grupo']) ?></td>
              <td><?= hora($a['hora_entrada'] ?? $a['ultimo_movimiento']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <!-- YA SALIERON -->
    <div class="seccion-titulo">
      <h2>⚪ Ya salieron</h2>
      <span class="badge badge-gris"><?= count($salieron) ?></span>
    </div>
    <div class="tabla-wrap">
      <table class="tabla-plantel">
        <thead>
          <tr>
            <th>Código</th>
            <th>Nombre</th>
            <th>Grado</th>
            <th>Grupo</th>
            <th>Hora de entrada</th>
            <th>Hora de salida</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$salieron): ?>
            <tr><td colspan="6" class="vacio">Ningún alumno ha salido con este filtro.</td></tr>
          <?php else: foreach ($salieron as $a): ?>
            <tr>
              <td><?= htmlspecialchars($a['matricula'] ?? '') ?></td>
              <td><?= htmlspecialchars($a['nombre']) ?></td>
              <td><?= htmlspecialchars($a['grado']) ?></td>
              <td><?= htmlspecialchars($a['grupo']) ?></td>
              <td><?= hora($a['hora_entrada']) ?></td>
              <td><?= hora($a['ultimo_movimiento']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </main>

</div>

</body>
</html>
