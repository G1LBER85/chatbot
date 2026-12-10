<?php
require_once __DIR__ . '/login/php/inicio/auth.php';
require '../conexion.php';

// Estandarizar la variable de conexión
if (!isset($conn) && isset($conexion)) {
    $conn = $conexion;
}

$paginaActual = 'administradores';
$accion = $_GET['accion'] ?? '';
$mensaje = '';
$tipo_mensaje = '';

// Claves de módulos principales (sin 'configuracion', que va aparte a la derecha)
$modulosPrincipales = [
    'dashboard'         => '🏠 Dashboard',
    'credencializacion' => '🪪 Credencialización',
    'alumnos'           => '🎓 Alumnos',
    'tablas'            => '📊 Tablas',
    'administradores'   => '👤 Administradores',
    'telegram'          => '🤖 Telegram',
    'importar'          => '📋 Importar Alumnos',
    'imagenes'          => '🖼️ Cargar Imágenes',
    'cola'              => '📬 Monitor de Cola',
];
$clavesPrincipales = array_keys($modulosPrincipales);
$clavesPermitidas  = array_merge($clavesPrincipales, ['configuracion']);

// [CARGAR DATOS PARA EDITAR]
$adminEdit = null;
if ($accion === 'editar' && isset($_GET['id'])) {
    $idEdit = (int)$_GET['id'];
    $stmtEdit = $conn->prepare("SELECT * FROM usuarios WHERE id = ?");
    $stmtEdit->bind_param("i", $idEdit);
    $stmtEdit->execute();
    $adminEdit = $stmtEdit->get_result()->fetch_assoc();
    $stmtEdit->close();
}

/**
 * Verifica la contraseña contra la clave 'clave_configuracion' guardada en la tabla `configuracion`
 */
function verificarClaveConfiguracion(mysqli $conn, string $claveIngresada): bool {
    if ($claveIngresada === '') {
        return false;
    }

    $stmt = $conn->prepare("SELECT valor FROM configuracion WHERE clave = 'clave_configuracion' LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $valorGuardado = (string)($row['valor'] ?? '');
    if ($valorGuardado === '') {
        return false;
    }

    if (preg_match('/^\$(2y|2a|2b|argon2)/', $valorGuardado)) {
        return password_verify($claveIngresada, $valorGuardado);
    }

    return hash_equals($valorGuardado, $claveIngresada);
}

// [PROCESAR FORMULARIO: AGREGAR O EDITAR]
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre      = trim($_POST['nombre'] ?? '');
    $correo      = trim($_POST['correo'] ?? '');
    $usuario     = trim($_POST['usuario'] ?? '');
    $contrasena  = trim($_POST['contrasena'] ?? '');
    $claveConfig = trim($_POST['clave_configuracion'] ?? '');

    $marcados = isset($_POST['permisos']) && is_array($_POST['permisos']) ? $_POST['permisos'] : [];
    $marcados = array_values(array_intersect($marcados, $clavesPermitidas));

    if (!in_array('dashboard', $marcados, true)) {
        array_unshift($marcados, 'dashboard');
    }

    $principalesMarcados = array_values(array_intersect($marcados, $clavesPrincipales));
    $seleccionoTodosPrincipales = (count($principalesMarcados) === count($clavesPrincipales));
    $quiereTodo = (isset($_POST['permiso_todo']) && $_POST['permiso_todo'] === 'todo') || $seleccionoTodosPrincipales;

    $quiereConfig = in_array('configuracion', $marcados, true);
    $autorizoConfig = true;

    if ($quiereConfig) {
        if (!verificarClaveConfiguracion($conn, $claveConfig)) {
            $autorizoConfig = false;
            $quiereConfig = false;
        }
    }

    $listaFinal = [];
    if ($quiereTodo) {
        $listaFinal[] = 'todo';
    } else {
        $listaFinal = array_unique($principalesMarcados);
    }

    if ($quiereConfig) {
        $listaFinal[] = 'configuracion';
    }

    $permisos = implode(',', $listaFinal);

    if (isset($_POST['guardar_edicion']) && isset($_POST['id_admin'])) {
        // ACTUALIZAR REGISTRO
        $idAdmin = (int)$_POST['id_admin'];

        if (!empty($contrasena)) {
            $passHash = password_hash($contrasena, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE usuarios SET nombre_completo = ?, correo = ?, usuario = ?, contrasena = ?, permisos = ? WHERE id = ?");
            $stmt->bind_param("sssssi", $nombre, $correo, $usuario, $passHash, $permisos, $idAdmin);
        } else {
            $stmt = $conn->prepare("UPDATE usuarios SET nombre_completo = ?, correo = ?, usuario = ?, permisos = ? WHERE id = ?");
            $stmt->bind_param("ssssi", $nombre, $correo, $usuario, $permisos, $idAdmin);
        }

        if ($stmt->execute()) {
            if (!$autorizoConfig) {
                header("Location: administradores.php?accion=editar&id={$idAdmin}&clave_error=1");
            } else {
                header("Location: administradores.php?editado=1");
            }
            exit;
        } else {
            $mensaje = "❌ Error al actualizar el administrador: " . $stmt->error;
            $tipo_mensaje = "error";
            $accion = 'editar';
        }

    } elseif (isset($_POST['agregar'])) {
        // INSERTAR NUEVO REGISTRO
        if ($nombre && $correo && $usuario && $contrasena) {
            $stmtDup = $conn->prepare("SELECT id FROM usuarios WHERE (usuario = ? OR correo = ?) LIMIT 1");
            $stmtDup->bind_param("ss", $usuario, $correo);
            $stmtDup->execute();
            $existente = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if ($existente) {
                $mensaje = "⚠️ El usuario o correo electrónico ya se encuentra registrado";
                $tipo_mensaje = "warning";
                $accion = 'nuevo';
            } else {
                $passHash = password_hash($contrasena, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO usuarios (nombre_completo, correo, usuario, contrasena, permisos) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssss", $nombre, $correo, $usuario, $passHash, $permisos);

                if ($stmt->execute()) {
                    $redir = $autorizoConfig ? "administradores.php?agregado=1" : "administradores.php?agregado=1&clave_error=1";
                    header("Location: {$redir}");
                    exit;
                } else {
                    $mensaje = "❌ Error al agregar administrador: " . $stmt->error;
                    $tipo_mensaje = "error";
                    $accion = 'nuevo';
                }
            }
        } else {
            $mensaje = "⚠️ Completa todos los campos obligatorios";
            $tipo_mensaje = "warning";
            $accion = 'nuevo';
        }
    }
}

// [PROCESO: ELIMINAR ADMINISTRADOR]
if (isset($_GET['eliminar'])) {
    $idEliminar = (int)$_GET['eliminar'];
    $stmtDel = $conn->prepare("DELETE FROM usuarios WHERE id = ?");
    $stmtDel->bind_param("i", $idEliminar);
    if ($stmtDel->execute()) {
        header("Location: administradores.php?eliminado=1");
        exit;
    }
}

// Mensajes dinámicos
if (isset($_GET['agregado'])) { $mensaje = "✅ Administrador agregado correctamente"; $tipo_mensaje = "success"; }
if (isset($_GET['editado'])) { $mensaje = "✅ Administrador actualizado correctamente"; $tipo_mensaje = "success"; }
if (isset($_GET['eliminado'])) { $mensaje = "✅ Administrador eliminado correctamente"; $tipo_mensaje = "success"; }
if (isset($_GET['clave_error'])) {
    $mensaje = "⚠️ Se guardaron los permisos principales, pero NO se asignó 'configuracion' porque la contraseña de confirmación fue incorrecta.";
    $tipo_mensaje = "warning";
}

// Obtener administradores
$administradores = null;
if ($accion !== 'nuevo' && $accion !== 'editar') {
    $administradores = $conn->query("SELECT * FROM usuarios ORDER BY id DESC");
}

$mostrandoFormulario = ($accion === 'nuevo' || $accion === 'editar');

$permisosActuales = [];
if ($adminEdit && !empty($adminEdit['permisos'])) {
    $permisosActuales = array_map('trim', explode(',', $adminEdit['permisos']));
}
$esAccesoTotal = ($adminEdit && ($adminEdit['permisos'] === 'todo' || in_array('todo', $permisosActuales, true)));
$tieneConfiguracion = ($adminEdit && in_array('configuracion', $permisosActuales, true));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Administradores — Panel ChecaBot</title>
  <link rel="stylesheet" href="css/panel.css">
  <style>
    .permisos-layout {
      display: flex;
      gap: 16px;
      align-items: stretch;
      flex-wrap: wrap;
    }
    .permisos-principales {
      flex: 1 1 420px;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
      gap: 10px;
      align-content: start;
    }
    .permiso-config-lado {
      flex: 0 0 260px;
      border-left: 2px dashed #cbd5e1;
      padding-left: 16px;
      display: flex;
      flex-direction: column;
      justify-content: flex-start;
      gap: 10px;
    }
    @media (max-width: 768px) {
      .permiso-config-lado {
        flex: 1 1 100%;
        border-left: none;
        border-top: 2px dashed #cbd5e1;
        padding-left: 0;
        padding-top: 14px;
      }
    }
  </style>
</head>
<body>

<div class="layout">

  <?php include '../sidebar/sidebar.php'; ?>

  <main class="contenido">

    <?php if ($mensaje): ?>
      <div class="mensaje <?= $tipo_mensaje ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if (!$mostrandoFormulario): ?>

      <!-- INCLUSIÓN DE LA TABLA DESDE LA CARPETA TABLAS -->
      <?php include 'tablas/tabla_administradores.php'; ?>

    <?php else: ?>

      <!-- [FORMULARIO: NUEVO / EDITAR] -->
      <div class="panel-header">
        <div>
          <h1><?= $accion === 'editar' ? '✏️ Editar Administrador' : '➕ Agregar Nuevo Administrador' ?></h1>
          <p><?= $accion === 'editar' ? 'Modifica los datos o permisos de la cuenta' : 'Todos los campos son obligatorios' ?></p>
        </div>
      </div>

      <div class="form-box">
        <form method="POST">
          <?php if ($accion === 'editar'): ?>
            <input type="hidden" name="id_admin" value="<?= $adminEdit['id'] ?>">
          <?php endif; ?>

          <div class="form-row">
            <div class="form-group">
              <label>Nombre Completo *</label>
              <input type="text" name="nombre" value="<?= htmlspecialchars($adminEdit['nombre_completo'] ?? '') ?>" placeholder="Ejemplo: Juan Pérez" required>
            </div>
            <div class="form-group">
              <label>Correo Electrónico *</label>
              <input type="email" name="correo" value="<?= htmlspecialchars($adminEdit['correo'] ?? '') ?>" placeholder="correo@ejemplo.com" required>
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label>Usuario *</label>
              <input type="text" name="usuario" value="<?= htmlspecialchars($adminEdit['usuario'] ?? '') ?>" placeholder="Ejemplo: admin_juan" required>
            </div>
            
            <!-- CAMPO CONTRASEÑA CON OPCIÓN MOSTRAR/OCULTAR -->
            <div class="form-group">
              <label>Contraseña <?= $accion === 'editar' ? '(Opcional)' : '*' ?></label>
              <div style="position: relative; display: flex; align-items: center;">
                <input 
                  type="password" 
                  name="contrasena" 
                  id="inputContrasena"
                  placeholder="<?= $accion === 'editar' ? 'Escribe una nueva para cambiarla' : '••••••••' ?>" 
                  <?= $accion === 'nuevo' ? 'required' : '' ?>
                  style="width: 100%; padding-right: 40px;"
                >
                <button 
                  type="button" 
                  onclick="togglePassword()" 
                  style="position: absolute; right: 10px; background: none; border: none; cursor: pointer; font-size: 16px;"
                  title="Mostrar / Ocultar contraseña"
                >
                  👁️
                </button>
              </div>
            </div>
          </div>

          <!-- PERMISOS -->
          <div class="form-group" style="margin-top: 15px;">
            <label>Permisos de acceso en el Panel *</label>
            <small style="display:block; margin-bottom:10px; color:#666;">Selecciona las secciones permitidas para esta cuenta:</small>
            
            <div style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: 10px;">
              <label style="font-weight: bold; color: #0d9488; cursor: pointer;">
                <input type="checkbox" name="permiso_todo" value="todo" id="perm_todo" onchange="marcarTodos(this)" <?= $esAccesoTotal ? 'checked' : '' ?>> 🌐 Acceso Total (Todo)
              </label>
              <hr style="border: 0; border-top: 1px solid #cbd5e1; margin: 5px 0;">

              <div class="permisos-layout">
                <div class="permisos-principales">
                  <?php 
                    foreach ($modulosPrincipales as $key => $label):
                      $esDashboard = ($key === 'dashboard');
                      $checked = ($esDashboard || $esAccesoTotal || in_array($key, $permisosActuales, true)) ? 'checked' : '';
                      $disabled = $esDashboard ? 'disabled' : '';
                  ?>
                    <label style="<?= $esDashboard ? 'opacity: 0.85; font-weight: 600;' : '' ?>">
                      <input 
                        type="checkbox" 
                        name="permisos[]" 
                        value="<?= $key ?>" 
                        class="perm-item" 
                        <?= $checked ?> 
                        <?= $disabled ?>
                        onchange="sincronizarTodo()"
                      > 
                      <?= $label ?> <?= $esDashboard ? '<small style="color:#0d9488;">(Obligatorio)</small>' : '' ?>
                    </label>

                    <?php if ($esDashboard): ?>
                      <input type="hidden" name="permisos[]" value="dashboard">
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>

                <!-- CONFIGURACIÓN A UN LADO CON CONTRASEÑA DE AUTORIZACIÓN -->
                <div class="permiso-config-lado">
                  <label style="font-weight: 700; color: #1e293b; cursor: pointer;">
                    <input
                      type="checkbox"
                      name="permisos[]"
                      value="configuracion"
                      id="perm_configuracion"
                      <?= $tieneConfiguracion ? 'checked' : '' ?>
                      onchange="toggleClaveConfig()"
                    >
                    ⚙️ Configuración
                  </label>
                  <small style="color:#64748b; line-height:1.35;">
                    Permiso independiente. Requiere contraseña para agregarse.
                  </small>

                  <div id="cajaClaveConfig" style="display: <?= $tieneConfiguracion ? 'block' : 'none' ?>;">
                    <label for="clave_configuracion" style="font-size:12px; color:#334155; display:block; margin-bottom:4px;">
                      Contraseña para Configuración *
                    </label>
                    <input
                      type="password"
                      name="clave_configuracion"
                      id="clave_configuracion"
                      placeholder="Contraseña de configuración"
                      autocomplete="off"
                      style="width:100%; padding:8px; border:1px solid #cbd5e1; border-radius:6px;"
                    >
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div style="display: flex; gap: 10px; margin-top: 20px;">
            <button type="submit" name="<?= $accion === 'editar' ? 'guardar_edicion' : 'agregar' ?>" value="1" class="btn btn-primary">
              <?= $accion === 'editar' ? '💾 Guardar Cambios' : '➕ Agregar Administrador' ?>
            </button>
            <a href="administradores.php" class="btn btn-secondary">← Cancelar</a>
          </div>
        </form>
      </div>

      <script>
        function sincronizarTodo() {
          const items = Array.from(document.querySelectorAll('.perm-item'));
          const cbTodo = document.getElementById('perm_todo');
          if (cbTodo && items.length > 0) {
            cbTodo.checked = items.every(cb => cb.checked);
          }
        }

        function toggleClaveConfig() {
          const cbConfig = document.getElementById('perm_configuracion');
          const caja = document.getElementById('cajaClaveConfig');
          const inputClave = document.getElementById('clave_configuracion');
          const activo = Boolean(cbConfig && cbConfig.checked);

          caja.style.display = activo ? 'block' : 'none';
          if (inputClave) {
            inputClave.required = activo;
            if (!activo) inputClave.value = '';
          }
        }

        function marcarTodos(source) {
          const checkboxes = document.querySelectorAll('.perm-item:not([disabled])');
          checkboxes.forEach(cb => cb.checked = source.checked);
        }

        function togglePassword() {
          const input = document.getElementById('inputContrasena');
          input.type = (input.type === 'password') ? 'text' : 'password';
        }

        document.addEventListener('DOMContentLoaded', function () {
          sincronizarTodo();
          toggleClaveConfig();
        });
      </script>
    <?php endif; ?>

  </main>
</div>

</body>
</html>