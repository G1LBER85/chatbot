<?php
require_once __DIR__ . '/login/php/inicio/auth.php';
require '../conexion.php';
$paginaActual = 'cargar_imagenes';
$mensaje = '';
$tipo_mensaje = '';
$fotoNueva = '';

// ── Procesar subida de foto ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['alumno_id'])) {

    $id   = intval($_POST['alumno_id']);
    $curp = trim($_POST['alumno_curp'] ?? '');

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

        $extension = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));

        if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {

            $carpetaFotos = __DIR__ . '/../fotos';
            if (!is_dir($carpetaFotos)) {
                mkdir($carpetaFotos, 0755, true);
            }

            $nombreArchivo = strtoupper($curp) . '.' . $extension;
            $rutaDestino   = $carpetaFotos . '/' . $nombreArchivo;
            $rutaBD        = 'fotos/' . $nombreArchivo;

            if (move_uploaded_file($_FILES['foto']['tmp_name'], $rutaDestino)) {

              // Borrar la foto anterior si tenía otra extensión (jpg, jpeg o png)
              foreach (['jpg', 'jpeg', 'png'] as $ext) {
                  $vieja = $carpetaFotos . '/' . strtoupper($curp) . '.' . $ext;
                  if ($ext !== $extension && file_exists($vieja)) {
                      unlink($vieja);
                  }
              }

              $stmt = $conn->prepare("UPDATE alumnos SET foto = ? WHERE id = ?");
              $stmt->bind_param("si", $rutaBD, $id);

              if ($stmt->execute()) {
                  $mensaje      = "✅ La imagen se actualizó correctamente";
                  $tipo_mensaje = "success";
                  $fotoNueva    = $rutaBD;
              } else {
                  $mensaje      = "❌ Error al guardar en la base de datos";
                  $tipo_mensaje = "error";
              }
              $stmt->close();

            } else {
                $mensaje      = "❌ No se pudo mover el archivo";
                $tipo_mensaje = "error";
            }

        } else {
            $mensaje      = "⚠️ Solo se permiten archivos JPG, JPEG o PNG";
            $tipo_mensaje = "warning";
        }

    } else {
        $mensaje      = "⚠️ No se recibió ningún archivo";
        $tipo_mensaje = "warning";
    }
}

// Si la subida viene de JavaScript (sin recargar la página), responder en JSON
if (isset($_POST['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'mensaje' => $mensaje,
        'tipo'    => $tipo_mensaje,
        'foto'    => $fotoNueva ? '../' . $fotoNueva . '?v=' . time() : ''
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Consultar alumnos ──
$alumnos = $conn->query("
  SELECT id, nombre, grado, grupo, CURP, foto 
  FROM alumnos 
  ORDER BY grado ASC, grupo ASC, nombre ASC");
?>


<!DOCTYPE html>
<html lang="es">

  <head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
      Cargar Imágenes — Panel de Administrador ChecaBot
    </title>

    <link rel="stylesheet" href="css/panel.css">
    <link rel="stylesheet" href="css/cargar_imagenes.css">

  </head>

  <body>

    <div class="layout">

      <?php include '../sidebar/sidebar.php'; ?>

      <main class="contenido">

        <div id="mensajeFoto" class="mensaje"
          style="display:none; position:fixed; top:20px; right:20px; z-index:2000; max-width:700px; font-size:25px;">
        </div>

        <div class="panel-header">
          <div>
            <h1>Cargar Imágenes</h1>
            <p>Sube o actualiza la foto de cada alumno</p>
          </div>
        </div>

        <!-- Filtros -->
        <div class="form-box" style="margin-bottom: 20px;">
          <div style="display:flex; flex-wrap:wrap; justify-content:space-between; gap:20px;">
            <div style="display:flex; gap:14px; flex-wrap:wrap;">
              <div class="form-group" style="margin-bottom:0;">
                <label>Grado</label>
                <select id="filtroGrado">
                  <option value="">Todos</option>
                  <?php for ($g = 1; $g <= 6; $g++): ?>
                    <option value="<?= $g ?>"><?= $g ?></option>
                  <?php endfor; ?>
                </select>
              </div>
              <div class="form-group" style="margin-bottom:0;">
                <label>Grupo</label>
                <select id="filtroGrupo">
                  <option value="">Todos</option>
                  <?php foreach (range('A', 'J') as $letra): ?>
                    <option value="<?= $letra ?>"><?= $letra ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Fotografía</label>

                <select id="filtroFoto">
                    <option value="">Todos</option>
                    <option value="si">Con fotografía</option>
                    <option value="no">Sin fotografía</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0; flex:1; min-width:220px;">
              <label>Buscar por nombre</label>
              <input type="text" id="filtroNombre" placeholder="Ejemplo: Juan Pérez" autocomplete="off">
            </div>
          </div>
        </div>

        <?php if ($alumnos && $alumnos->num_rows > 0): ?>
        <table id="tablaAlumnos">
          <thead>
            <tr>
              <th>Foto</th>
              <th>Nombre</th>
              <th>Grado/Grupo</th>
              <th>CURP</th>
              <th>Cargar foto</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($alumno = $alumnos->fetch_assoc()): ?>
            <tr
              data-grado="<?= htmlspecialchars($alumno['grado']) ?>"
              data-grupo="<?= htmlspecialchars($alumno['grupo']) ?>"
              data-nombre="<?= htmlspecialchars(mb_strtolower($alumno['nombre'], 'UTF-8')) ?>"
              data-foto="<?= !empty($alumno['foto']) ? 'si' : 'no' ?>">
              <td id="foto-<?= $alumno['id'] ?>">
                <?php if (!empty($alumno['foto'])): ?>
                  <?php $rutaFoto = '../' . str_replace('\\', '/', $alumno['foto']); ?>
                  <img class="foto-mini" src="<?= htmlspecialchars($rutaFoto) ?>?v=<?= @filemtime(__DIR__ . '/' . $rutaFoto) ?: time() ?>" alt="">
                <?php else: ?>
                  <span class="foto-mini" style="display:inline-flex;align-items:center;justify-content:center;">🧑</span>
                <?php endif; ?>
              </td>
              <td><strong><?= htmlspecialchars($alumno['nombre']) ?></strong></td>
              <td><?= htmlspecialchars($alumno['grado']) ?><?= $alumno['grupo'] ? ' ' . htmlspecialchars($alumno['grupo']) : '' ?></td>
              <td><?= $alumno['CURP'] ? htmlspecialchars($alumno['CURP']) : '<span style="color:#bbb;">Sin capturar</span>' ?></td>
              <td>
                <form method="POST" enctype="multipart/form-data" id="form-<?= $alumno['id'] ?>">
                  <input type="hidden" name="alumno_id"   value="<?= $alumno['id'] ?>">
                  <input type="hidden" name="alumno_curp" value="<?= htmlspecialchars($alumno['CURP']) ?>">
                  <input type="file"   name="foto" id="archivo-<?= $alumno['id'] ?>" accept=".jpg,.jpeg,.png" style="display:none"
                    onchange="this.closest('form').submit()">
                </form>
                <button
                  class="btn-camara"
                  title="Subir foto de <?= htmlspecialchars($alumno['nombre']) ?>"
                  onclick="abrirModalFoto(<?= $alumno['id'] ?>, '<?= htmlspecialchars(addslashes($alumno['nombre'])) ?>')">
                  📷
                </button>
              </td>
            </tr>
            <?php endwhile; ?>
            <tr id="filaSinResultados" style="display:none;">
              <td colspan="5" class="empty-state">No se encontraron alumnos con esos filtros.</td>
            </tr>
          </tbody>
        </table>

        <script>
          (function () {
            const filtroGrado  = document.getElementById('filtroGrado');
            const filtroGrupo  = document.getElementById('filtroGrupo');
            const filtroNombre = document.getElementById('filtroNombre');
            const filtroFoto = document.getElementById('filtroFoto');
            const filas        = document.querySelectorAll('#tablaAlumnos tbody tr[data-nombre]');
            const filaSin      = document.getElementById('filaSinResultados');

            function aplicarFiltros() {
              const grado  = filtroGrado.value;
              const grupo  = filtroGrupo.value;
              const foto   = filtroFoto.value;
              const nombre = quitarAcentos(filtroNombre.value.trim());
              let visibles = 0;

              function quitarAcentos(texto) {
                return texto
                  .normalize('NFD')
                  .replace(/[\u0300-\u036f]/g, '')
                  .toLowerCase();
              }

              filas.forEach(function (fila) {
                const ok = (grado  === '' || fila.dataset.grado  === grado)  &&
                          (grupo  === '' || fila.dataset.grupo  === grupo)  &&
                          (foto   === '' || fila.dataset.foto   === foto) &&
                          (nombre === '' || quitarAcentos(fila.dataset.nombre).includes(nombre));
                fila.style.display = ok ? '' : 'none';
                if (ok) visibles++;
              });

              filaSin.style.display = visibles === 0 ? '' : 'none';
            }

            filtroGrado.addEventListener('change', aplicarFiltros);
            filtroGrupo.addEventListener('change', aplicarFiltros);
            filtroFoto.addEventListener('change', aplicarFiltros);
            filtroNombre.addEventListener('input',  aplicarFiltros);
            
          })();

        </script>

        <?php else: ?>
          <div class="empty-state"><p>No hay alumnos registrados aún.</p></div>
        <?php endif; ?>

      </main>
    </div>

    <!-- ── Modal: elegir opción ── -->
    <div class="modal-foto-overlay" id="modalFoto">
      <div class="modal-foto-caja">
        <div class="modal-foto-titulo">📷 Subir foto del alumno</div>
        <div class="modal-foto-alumno" id="modalFotoNombre"></div>
        <div class="modal-foto-opciones">
          <button class="btn-opcion btn-opcion-archivo">
            📁<span>Desde archivos</span>
            <input type="file" accept=".jpg,.jpeg,.png" onchange="seleccionarArchivo(this)">
          </button>
          <button class="btn-opcion btn-opcion-camara" onclick="abrirCamara()">
            📸<span>Tomar foto</span>
          </button>
        </div>
        <button class="btn-cancelar-modal" onclick="cerrarModalFoto()">Cancelar</button>
      </div>
    </div>

    <!-- ── Modal: cámara ── -->
    <div class="modal-camara-overlay" id="modalCamara">
      <div class="modal-camara-caja">
        <div class="modal-camara-titulo" id="modalCamaraNombre"></div>
        <select id="selectCamara" onchange="cambiarCamara(this.value)"
        style="width:100%; padding:8px; border-radius:6px; font-size:14px;"></select>
        <video id="videoStream" autoplay playsinline style="transform: scaleX(-1);"></video>
        <canvas id="canvasCaptura"></canvas>
        <div class="camara-botones">
          <button class="btn-capturar" onclick="capturarFoto()">📸 Capturar</button>
          <button class="btn-cerrar-camara" onclick="cerrarCamara()">✕ Cancelar</button>
        </div>
      </div>
    </div>

    <script>
      let alumnoIdActual   = null;
      let streamActual     = null;

      function abrirModalFoto(id, nombre) {
        alumnoIdActual = id;
        document.getElementById('modalFotoNombre').textContent = nombre;
        document.getElementById('modalFoto').classList.add('visible');
      }

      function cerrarModalFoto() {
        document.getElementById('modalFoto').classList.remove('visible');
      }

      function enviarFoto(id) {
        const datos = new FormData(document.getElementById('form-' + id));
        datos.append('ajax', '1');

        fetch(location.href, { method: 'POST', body: datos })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            const caja = document.getElementById('mensajeFoto');
            caja.className = 'mensaje ' + res.tipo;
            caja.textContent = res.mensaje;
            caja.style.display = 'block';
            setTimeout(function () { caja.style.display = 'none'; }, 4000);

            if (res.foto) {
              document.getElementById('foto-' + id).innerHTML =
                '<img class="foto-mini" src="' + res.foto + '" alt="">';
            }
          })
          .catch(function () {
            alert('No se pudo subir la foto. Intenta de nuevo.');
          });
      }

      function seleccionarArchivo(input) {
        if (!input.files || !input.files[0]) return;
        const fileInput = document.getElementById('archivo-' + alumnoIdActual);
        const dataTransfer = new DataTransfer();
        dataTransfer.items.add(input.files[0]);
        fileInput.files = dataTransfer.files;
        cerrarModalFoto();
        enviarFoto(alumnoIdActual);
      }

      function iniciarCamara(deviceId) {
        if (streamActual) {
          streamActual.getTracks().forEach(function(t) { t.stop(); });
        }
        const video = deviceId ? { deviceId: { exact: deviceId } } : true;

        return navigator.mediaDevices.getUserMedia({ video: video })
          .then(function(stream) {
            streamActual = stream;
            document.getElementById('videoStream').srcObject = stream;
          });
      }

      function llenarListaCamaras() {
        const lista = document.getElementById('selectCamara');

        return navigator.mediaDevices.enumerateDevices().then(function(dispositivos) {
          lista.innerHTML = '';
          dispositivos
            .filter(function(d) { return d.kind === 'videoinput'; })
            .forEach(function(c, i) {
              const op = document.createElement('option');
              op.value = c.deviceId;
              op.textContent = c.label || ('Cámara ' + (i + 1));
              lista.appendChild(op);
            });

          // Marcar la que realmente se está usando
          lista.value = streamActual.getVideoTracks()[0].getSettings().deviceId;
        });
      }

      function abrirCamara() {
        cerrarModalFoto();
        document.getElementById('modalCamaraNombre').textContent =
          document.getElementById('modalFotoNombre').textContent;
        document.getElementById('modalCamara').classList.add('visible');

        iniciarCamara(localStorage.getItem('camaraElegida'))
          .catch(function() { return iniciarCamara(null); })  // si la guardada ya no está, usa la predeterminada
          .then(llenarListaCamaras)
          .catch(function() {
            alert('No se pudo acceder a la cámara. Verifica que esté conectada y que el navegador tenga permiso.');
            cerrarCamara();
          });
      }

      function cambiarCamara(deviceId) {
        localStorage.setItem('camaraElegida', deviceId);
        iniciarCamara(deviceId).catch(function() {
          alert('No se pudo abrir esa cámara.');
        });
      }

      function cerrarCamara() {
        if (streamActual) {
          streamActual.getTracks().forEach(function(track) { track.stop(); });
          streamActual = null;
        }
        document.getElementById('videoStream').srcObject = null;
        document.getElementById('modalCamara').classList.remove('visible');
      }

      function capturarFoto() {
        const video  = document.getElementById('videoStream');
        const canvas = document.getElementById('canvasCaptura');
        canvas.width  = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.translate(canvas.width, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(video, 0, 0);

        canvas.toBlob(function(blob) {
          const archivo = new File([blob], 'foto.jpg', { type: 'image/jpeg' });
          const fileInput = document.getElementById('archivo-' + alumnoIdActual);
          const dataTransfer = new DataTransfer();
          dataTransfer.items.add(archivo);
          fileInput.files = dataTransfer.files;
          cerrarCamara();
          enviarFoto(alumnoIdActual);
        }, 'image/jpeg', 0.92);
      }
    </script>

  </body>
</html>