<?php
require_once __DIR__ . '/login/php/inicio/auth.php';
require '../conexion.php';

$paginaActual = 'cargar_imagenes';
$mensaje      = '';
$tipo_mensaje = '';
$fotoNueva    = '';

// ── Procesar subida de foto ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['alumno_id'])) {

    $id   = intval($_POST['alumno_id']);
    $curp = strtoupper(trim($_POST['alumno_curp'] ?? ''));

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

        $extension = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));

        if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {

            $carpetaFotos = __DIR__ . '/../fotos';
            if (!is_dir($carpetaFotos)) {
                mkdir($carpetaFotos, 0755, true);
            }

            $nombreArchivo = $curp . '.' . $extension;
            $rutaDestino   = $carpetaFotos . '/' . $nombreArchivo;
            $rutaBD        = 'fotos/' . $nombreArchivo;

            if (move_uploaded_file($_FILES['foto']['tmp_name'], $rutaDestino)) {

                // Borrar la foto anterior si tenía otra extensión
                foreach (['jpg', 'jpeg', 'png'] as $ext) {
                    $vieja = $carpetaFotos . '/' . $curp . '.' . $ext;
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
                $mensaje      = "❌ No se pudo guardar el archivo";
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

// Respuesta JSON para la subida sin recargar la página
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
    ORDER BY grado ASC, grupo ASC, nombre ASC
");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cargar Imágenes — Panel de Administrador ChecaBot</title>
    <link rel="stylesheet" href="css/panel.css">
    <link rel="stylesheet" href="css/cargar_imagenes.css">
    <style>
        .aviso-camara {
            display: none;
            margin-bottom: 16px;
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 15px;
            line-height: 1.5;
        }
        .aviso-camara.visible { display: block; }
        .aviso-camara.info    { background: #e7f3ff; color: #1a4f8a; }
        .aviso-camara.warning { background: #fff8e1; color: #7a5b00; }
        .aviso-camara.error   { background: #fdecea; color: #8a1c1c; }
        .aviso-camara.success { background: #e8f8ee; color: #1b5e33; }

        .camara-permiso {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        .camara-permiso select {
            padding: 8px 10px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-size: 14px;
            min-width: 220px;
        }
        .btn-permiso {
            padding: 9px 16px;
            border: none;
            border-radius: 8px;
            background: #048A81;
            color: #fff;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-permiso:disabled {
            background: #9aa5b1;
            cursor: not-allowed;
        }
        #videoStream {
            width: 100%;
            max-height: 360px;
            background: #000;
            border-radius: 10px;
<<<<<<< HEAD
=======
            transform: scaleX(-1);
>>>>>>> origin
        }
        #canvasCaptura { display: none; }
        .camara-cargando {
            color: #555;
            font-size: 14px;
            margin-top: 8px;
        }
    </style>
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
                            <img class="foto-mini"
                                 src="<?= htmlspecialchars($rutaFoto) ?>?v=<?= @filemtime(__DIR__ . '/' . $rutaFoto) ?: time() ?>"
                                 alt="">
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
                            <input type="file" name="foto" id="archivo-<?= $alumno['id'] ?>"
                                   accept=".jpg,.jpeg,.png" style="display:none">
                        </form>
                        <button class="btn-camara"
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
        <?php else: ?>
            <div class="empty-state"><p>No hay alumnos registrados aún.</p></div>
        <?php endif; ?>

    </main>
</div>

<<<<<<< HEAD
=======
<!-- ── Modal: vista previa de la foto ── -->
<div class="modal-foto-overlay" id="modalVista" onclick="cerrarVista()">
    <div class="modal-foto-caja" onclick="event.stopPropagation()" style="max-width:520px;">
        <div class="modal-foto-titulo" id="vistaNombre"></div>
        <img id="vistaImagen" src="" alt=""
             style="max-width:100%; max-height:65vh; border-radius:10px; margin:10px 0;">
        <button class="btn-cancelar-modal" onclick="cerrarVista()">Cerrar</button>
    </div>
</div>

>>>>>>> origin
<!-- ── Modal: elegir origen de la foto ── -->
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

        <div id="avisoCamara" class="aviso-camara info"></div>

        <div class="camara-permiso" id="controlesPermiso" style="display:none;">
            <button class="btn-permiso" id="btnPermitir" onclick="solicitarPermisoCamara()">
                🔓 Permitir cámara
            </button>
            <select id="selectorCamara" style="display:none;"></select>
        </div>

        <video id="videoStream" autoplay playsinline muted style="display:none;"></video>
        <canvas id="canvasCaptura"></canvas>

        <div class="camara-cargando" id="cargandoCamara" style="display:none;">Iniciando cámara...</div>

        <div class="camara-botones">
            <button class="btn-capturar" id="btnCapturar" onclick="capturarFoto()" disabled>📸 Capturar</button>
            <button class="btn-cerrar-camara" onclick="cerrarCamara()">✕ Cancelar</button>
        </div>
    </div>
</div>

<script>
    let alumnoIdActual = null;
    let streamActual   = null;

    const avisoCamara       = document.getElementById('avisoCamara');
    const controlesPermiso  = document.getElementById('controlesPermiso');
    const btnPermitir       = document.getElementById('btnPermitir');
    const selectorCamara    = document.getElementById('selectorCamara');
    const videoStream       = document.getElementById('videoStream');
    const btnCapturar       = document.getElementById('btnCapturar');
    const cargandoCamara    = document.getElementById('cargandoCamara');

    /* ================= MODALES ================= */

    function abrirModalFoto(id, nombre) {
        alumnoIdActual = id;
        document.getElementById('modalFotoNombre').textContent = nombre;
        document.getElementById('modalFoto').classList.add('visible');
    }

    function cerrarModalFoto() {
        document.getElementById('modalFoto').classList.remove('visible');
    }

    /* ================= AVISOS ================= */

    function mostrarAvisoCamara(tipo, texto) {
        avisoCamara.className = 'aviso-camara visible ' + tipo;
        avisoCamara.innerHTML = texto;
    }

    function ocultarAvisoCamara() {
        avisoCamara.className = 'aviso-camara';
        avisoCamara.innerHTML = '';
    }

    /* ================= PERMISOS ================= */

    /*
     * Revisa el estado del permiso de cámara sin mostrar ninguna ventana.
     * Estados posibles: 'granted' (concedido), 'prompt' (pedir), 'denied' (bloqueado).
     */
    async function revisarPermisoCamara() {
        if (!navigator.permissions || !navigator.permissions.query) {
            return 'prompt';   // algunos navegadores no soportan la consulta
        }
        try {
            const estado = await navigator.permissions.query({ name: 'camera' });
            return estado.state;
        } catch (e) {
            return 'prompt';
        }
    }

    /*
     * Pide permiso a la cámara. El navegador mostrará su ventana de permiso
     * solo cuando el usuario presione el botón, nunca de forma automática.
     */
    async function solicitarPermisoCamara() {
        btnPermitir.disabled = true;
        mostrarAvisoCamara('info', 'Esperando tu respuesta en la ventana del navegador...');

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: true });

            // Ya se tiene permiso: liberar esta prueba y listar las cámaras
            stream.getTracks().forEach(function (t) { t.stop(); });

            await cargarListaCamaras();
            controlesPermiso.style.display = '';
            btnPermitir.style.display = 'none';
            iniciarCamaraSeleccionada();

        } catch (error) {
            btnPermitir.disabled = false;
            manejarErrorCamara(error);
        }
    }

    /*
     * Llena el selector con las cámaras disponibles.
     * Los nombres solo aparecen después de conceder el permiso.
     */
    async function cargarListaCamaras() {
        const dispositivos = await navigator.mediaDevices.enumerateDevices();
        const camaras = dispositivos.filter(function (d) { return d.kind === 'videoinput'; });

        selectorCamara.innerHTML = '';

        if (camaras.length === 0) {
            throw new DOMException('No hay cámaras conectadas', 'NotFoundError');
        }

        camaras.forEach(function (camara, indice) {
            const opcion = document.createElement('option');
            opcion.value = camara.deviceId;
            opcion.textContent = camara.label || ('Cámara ' + (indice + 1));
            selectorCamara.appendChild(opcion);
        });

        selectorCamara.style.display = camaras.length > 1 ? '' : 'none';
        selectorCamara.onchange = iniciarCamaraSeleccionada;
    }

    /* ================= CÁMARA ================= */

    async function abrirCamara() {
        cerrarModalFoto();
        document.getElementById('modalCamaraNombre').textContent =
            document.getElementById('modalFotoNombre').textContent;
        document.getElementById('modalCamara').classList.add('visible');

        // Verificar que el navegador pueda usar la cámara (requiere HTTPS o localhost)
        if (!window.isSecureContext || !navigator.mediaDevices) {
            mostrarAvisoCamara('error',
                '<strong>No se puede usar la cámara en esta dirección.</strong><br>' +
                'Abre el sistema con <code>http://localhost/...</code> o con una dirección HTTPS.');
            return;
        }

        ocultarAvisoCamara();
        const estado = await revisarPermisoCamara();

        if (estado === 'granted') {
            // Ya tiene permiso: listar cámaras e iniciar directamente
            try {
                await cargarListaCamaras();
                controlesPermiso.style.display = '';
                btnPermitir.style.display = 'none';
                iniciarCamaraSeleccionada();
            } catch (error) {
                manejarErrorCamara(error);
            }

        } else if (estado === 'denied') {
            mostrarAvisoCamara('warning',
                '<strong>El permiso de cámara está bloqueado.</strong><br>' +
                'Para habilitarlo: haz clic en el ícono 🔒 de la barra de direcciones, ' +
                'cambia <em>Cámara</em> a <em>Permitir</em> y vuelve a abrir esta ventana.');

        } else {
            // 'prompt': mostrar el botón para pedir el permiso
            mostrarAvisoCamara('info',
                'Para tomar la foto necesitamos permiso para usar la cámara. ' +
                'Presiona el botón y acepta en la ventana del navegador.');
            controlesPermiso.style.display = '';
            btnPermitir.style.display = '';
            btnPermitir.disabled = false;
        }
    }

    /*
     * Inicia la cámara elegida en el selector.
     */
    async function iniciarCamaraSeleccionada() {
        detenerStream();
        btnCapturar.disabled = true;
        cargandoCamara.style.display = '';

        const restricciones = {
            video: selectorCamara.value
                ? { deviceId: { exact: selectorCamara.value } }
                : true
        };

        try {
            streamActual = await navigator.mediaDevices.getUserMedia(restricciones);
            videoStream.srcObject = streamActual;
            videoStream.style.display = 'block';

            await videoStream.play();

            cargandoCamara.style.display = 'none';
            btnCapturar.disabled = false;
            ocultarAvisoCamara();

        } catch (error) {
            cargandoCamara.style.display = 'none';
            manejarErrorCamara(error);
        }
    }

    function detenerStream() {
        if (streamActual) {
            streamActual.getTracks().forEach(function (t) { t.stop(); });
            streamActual = null;
        }
        videoStream.srcObject = null;
        videoStream.style.display = 'none';
    }

    function cerrarCamara() {
        detenerStream();
        btnCapturar.disabled = true;
        controlesPermiso.style.display = 'none';
        document.getElementById('modalCamara').classList.remove('visible');
    }

    /*
     * Convierte los errores del navegador en mensajes claros para el usuario.
     */
    function manejarErrorCamara(error) {
        const nombre = error && error.name ? error.name : '';

        if (nombre === 'NotAllowedError' || nombre === 'SecurityError') {
            mostrarAvisoCamara('error',
                '<strong>Permiso denegado.</strong><br>' +
                'No se puede tomar la foto sin permiso de cámara. ' +
                'Habilítalo en el ícono 🔒 de la barra de direcciones y vuelve a intentar.');
        } else if (nombre === 'NotFoundError' || nombre === 'OverconstrainedError') {
            mostrarAvisoCamara('error',
                '<strong>No se encontró una cámara.</strong><br>' +
                'Conecta una cámara o usa la opción <em>Desde archivos</em>.');
        } else if (nombre === 'NotReadableError' || nombre === 'AbortError') {
            mostrarAvisoCamara('error',
                '<strong>La cámara está ocupada.</strong><br>' +
                'Cierra otras aplicaciones o pestañas que la estén usando (Zoom, Teams, etc.) y vuelve a intentar.');
        } else {
            mostrarAvisoCamara('error',
                '<strong>No se pudo iniciar la cámara.</strong><br>' +
                'Puedes usar la opción <em>Desde archivos</em> como alternativa.');
        }

        console.error('Error de cámara:', error);
    }

    /* ================= CAPTURA ================= */

    function capturarFoto() {
        if (!streamActual || videoStream.videoWidth === 0) {
            mostrarAvisoCamara('warning', 'La cámara aún no está lista. Espera un momento e intenta de nuevo.');
            return;
        }

        const canvas = document.getElementById('canvasCaptura');
        canvas.width  = videoStream.videoWidth;
        canvas.height = videoStream.videoHeight;
<<<<<<< HEAD
        canvas.getContext('2d').drawImage(videoStream, 0, 0);
=======
        const ctx = canvas.getContext('2d');
        ctx.translate(canvas.width, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(videoStream, 0, 0);
>>>>>>> origin

        canvas.toBlob(function (blob) {
            const archivo = new File([blob], 'foto.jpg', { type: 'image/jpeg' });
            const fileInput = document.getElementById('archivo-' + alumnoIdActual);

            const transferencia = new DataTransfer();
            transferencia.items.add(archivo);
            fileInput.files = transferencia.files;

            cerrarCamara();
            enviarFoto(alumnoIdActual);
        }, 'image/jpeg', 0.92);
    }

    /* ================= SUBIDA ================= */

    function seleccionarArchivo(input) {
        if (!input.files || !input.files[0]) return;

        const fileInput = document.getElementById('archivo-' + alumnoIdActual);
        const transferencia = new DataTransfer();
        transferencia.items.add(input.files[0]);
        fileInput.files = transferencia.files;

        cerrarModalFoto();
        enviarFoto(alumnoIdActual);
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

<<<<<<< HEAD
    /* ================= FILTROS ================= */

    (function () {
        const filtroGrado  = document.getElementById('filtroGrado');
        const filtroGrupo  = document.getElementById('filtroGrupo');
        const filtroFoto   = document.getElementById('filtroFoto');
        const filtroNombre = document.getElementById('filtroNombre');
        const filas        = document.querySelectorAll('#tablaAlumnos tbody tr[data-nombre]');
        const filaSin      = document.getElementById('filaSinResultados');

=======
    /* ================= VISTA PREVIA ================= */

    function abrirVista(src, nombre) {
        document.getElementById('vistaNombre').textContent = nombre;
        document.getElementById('vistaImagen').src = src;
        document.getElementById('modalVista').classList.add('visible');
    }

    function cerrarVista() {
        document.getElementById('modalVista').classList.remove('visible');
    }

    // Un solo "oyente" para todos los círculos de foto de la tabla
    document.addEventListener('click', function (e) {
        const img = e.target.closest('img.foto-mini');
        if (!img) return;
        abrirVista(img.src, img.closest('tr').cells[1].textContent.trim());
    });

    /* ================= FILTROS ================= */

    (function () {
        const filtroGrado  = document.getElementById('filtroGrado');
        const filtroGrupo  = document.getElementById('filtroGrupo');
        const filtroFoto   = document.getElementById('filtroFoto');
        const filtroNombre = document.getElementById('filtroNombre');
        const filas        = document.querySelectorAll('#tablaAlumnos tbody tr[data-nombre]');
        const filaSin      = document.getElementById('filaSinResultados');

>>>>>>> origin
        function quitarAcentos(texto) {
            return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        }

        function aplicarFiltros() {
            const grado  = filtroGrado.value;
            const grupo  = filtroGrupo.value;
            const foto   = filtroFoto.value;
            const nombre = quitarAcentos(filtroNombre.value.trim());
            let visibles = 0;

            filas.forEach(function (fila) {
                const coincide =
                    (grado  === '' || fila.dataset.grado === grado) &&
                    (grupo  === '' || fila.dataset.grupo === grupo) &&
                    (foto   === '' || fila.dataset.foto  === foto)  &&
                    (nombre === '' || quitarAcentos(fila.dataset.nombre).includes(nombre));

                fila.style.display = coincide ? '' : 'none';
                if (coincide) visibles++;
            });

            if (filaSin) {
                filaSin.style.display = visibles === 0 ? '' : 'none';
            }
        }

        filtroGrado.addEventListener('change', aplicarFiltros);
        filtroGrupo.addEventListener('change', aplicarFiltros);
        filtroFoto.addEventListener('change', aplicarFiltros);
        filtroNombre.addEventListener('input', aplicarFiltros);
    })();
</script>

</body>
</html>