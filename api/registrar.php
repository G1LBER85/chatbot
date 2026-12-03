<?php
require_once __DIR__ . '/../telegram/config.php';   // TELEGRAM_TOKEN desde la BD
require_once __DIR__ . '/../conexion.php';

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('America/Mexico_City');

// ===== Parámetros de operación =====
const LONGITUD_CURP          = 18;    // una CURP siempre tiene 18 caracteres
const SEGUNDOS_LECTURA_DOBLE = 5;     // ignora una segunda lectura del mismo alumno en este lapso
const MINUTOS_MINIMOS_SALIDA = 30;    // tiempo mínimo entre entrada y salida (producción: 30)
const TIMEOUT_TELEGRAM       = 5;     // segundos de espera máxima a la API de Telegram

function responder($datos, $codigoHttp = 200) {
    http_response_code($codigoHttp);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$conn) {
    responder(['ok' => false, 'error' => 'Error de conexión: ' . mysqli_connect_error()], 500);
}

try {
    $datos = json_decode(file_get_contents('php://input'), true);

    if (!is_array($datos)) {
        responder(['ok' => false, 'error' => 'La solicitud no contiene un JSON válido'], 400);
    }

    $codigo = strtoupper(trim($datos['CURP'] ?? ''));

    if (strlen($codigo) !== LONGITUD_CURP) {
        responder([
            'ok'    => false,
            'error' => 'Lectura incompleta (' . strlen($codigo) . ' de ' . LONGITUD_CURP . ' caracteres). Acerca la credencial de nuevo.'
        ], 400);
    }

    // 1. Buscar alumno activo por CURP
    $stmtAlumno = $conn->prepare(
        "SELECT id, nombre, grado, grupo, tutor_chat_id
         FROM alumnos WHERE CURP = ? AND activo = 1 LIMIT 1"
    );
    if (!$stmtAlumno) throw new Exception('Error preparando búsqueda: ' . $conn->error);
    $stmtAlumno->bind_param('s', $codigo);
    $stmtAlumno->execute();
    $alumno = $stmtAlumno->get_result()->fetch_assoc();
    $stmtAlumno->close();

    if (!$alumno) {
        responder(['ok' => false, 'error' => 'Alumno no encontrado', 'codigo' => $codigo], 404);
    }

    $alumnoId = (int) $alumno['id'];

    // 2. Evitar lecturas dobles del mismo alumno
    $stmtDuplicado = $conn->prepare(
        "SELECT id FROM registros
         WHERE alumno_id = ? AND fecha_hora >= DATE_SUB(NOW(), INTERVAL ? SECOND) LIMIT 1"
    );
    if (!$stmtDuplicado) throw new Exception('Error preparando validación: ' . $conn->error);
    $segundosDuplicado = SEGUNDOS_LECTURA_DOBLE;
    $stmtDuplicado->bind_param('ii', $alumnoId, $segundosDuplicado);
    $stmtDuplicado->execute();
    $duplicado = $stmtDuplicado->get_result()->fetch_assoc();
    $stmtDuplicado->close();

    if ($duplicado) {
        responder(['ok' => false, 'error' => 'El código fue leído nuevamente demasiado rápido'], 429);
    }

    // 3. Último movimiento del día
    $stmtUltimo = $conn->prepare(
        "SELECT tipo, fecha_hora FROM registros
         WHERE alumno_id = ? AND fecha_hora >= CURDATE() AND fecha_hora < CURDATE() + INTERVAL 1 DAY
         ORDER BY id DESC LIMIT 1"
    );
    if (!$stmtUltimo) throw new Exception('Error preparando consulta de último movimiento: ' . $conn->error);
    $stmtUltimo->bind_param('i', $alumnoId);
    $stmtUltimo->execute();
    $ultimoRegistro = $stmtUltimo->get_result()->fetch_assoc();
    $stmtUltimo->close();

    // Si la última marca fue entrada, no se permite salida antes del tiempo mínimo
    if ($ultimoRegistro && $ultimoRegistro['tipo'] === 'entrada') {
        $segundosDesdeEntrada = time() - strtotime($ultimoRegistro['fecha_hora']);
        $segundosMinimos      = MINUTOS_MINIMOS_SALIDA * 30;

        if ($segundosDesdeEntrada < $segundosMinimos) {
            $minutosRestantes = (int) ceil(($segundosMinimos - $segundosDesdeEntrada) / 60);
            responder([
                'ok'        => false,
                'bloqueado' => true,
                'error'     => "Aún no puede registrar salida. Faltan {$minutosRestantes} min desde su entrada."
            ], 429);
        }
    }

    // Sin registros hoy o último = salida -> entrada; último = entrada -> salida
    $tipo = (!$ultimoRegistro || $ultimoRegistro['tipo'] === 'salida') ? 'entrada' : 'salida';

    // 4. Guardar el movimiento (antes de notificar)
    $stmtRegistro = $conn->prepare(
        "INSERT INTO registros (alumno_id, tipo, fecha_hora, mostrado) VALUES (?, ?, NOW(), 0)"
    );
    if (!$stmtRegistro) throw new Exception('Error preparando INSERT: ' . $conn->error);
    $stmtRegistro->bind_param('is', $alumnoId, $tipo);
    if (!$stmtRegistro->execute()) throw new Exception('Error al ejecutar INSERT: ' . $stmtRegistro->error);
    $registroId = $stmtRegistro->insert_id;
    $stmtRegistro->close();

    $hora = date('h:i A');

    // 5. Notificación por Telegram al tutor
    $telegramEnviado = false;
    $telegramError   = null;
    $chatIdTutor     = $alumno['tutor_chat_id'] ?? null;

    if (!empty($chatIdTutor)) {
        $emoji   = $tipo === 'entrada' ? '✅' : '🚪';
        $mensaje =
            "{$emoji} <b>ChecaBot Escuela</b>\n\n" .
            "👤 <b>" . htmlspecialchars($alumno['nombre'], ENT_QUOTES, 'UTF-8') . "</b>\n" .
            "📋 Registró su <b>{$tipo}</b>\n" .
            "🕐 {$hora}\n" .
            "🎓 Grado: " . htmlspecialchars(($alumno['grado'] ?? '') . ($alumno['grupo'] ?? ''), ENT_QUOTES, 'UTF-8');

        $payload = json_encode([
            'chat_id'    => (string) $chatIdTutor,
            'text'       => $mensaje,
            'parse_mode' => 'HTML'
        ], JSON_UNESCAPED_UNICODE);

        $contexto = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json; charset=UTF-8\r\n",
            'content'       => $payload,
            'timeout'       => TIMEOUT_TELEGRAM,
            'ignore_errors' => true
        ]]);

        $url = "https://api.telegram.org/bot" . TELEGRAM_TOKEN . "/sendMessage";
        $respuestaTelegram = @file_get_contents($url, false, $contexto);

        if ($respuestaTelegram === false) {
            $telegramError = 'No fue posible conectar con la API de Telegram';
        } else {
            $resultado = json_decode($respuestaTelegram, true);
            if (is_array($resultado) && ($resultado['ok'] ?? false) === true) {
                $telegramEnviado = true;
            } else {
                $telegramError = $resultado['description'] ?? 'Respuesta desconocida de Telegram';
            }
        }
    } else {
        $telegramError = 'El alumno no tiene tutor_chat_id registrado';
    }

    if ($telegramError) {
        file_put_contents(
            __DIR__ . '/../telegram_error.log',
            date('Y-m-d H:i:s') . " - registrar.php ({$alumno['nombre']}): {$telegramError}" . PHP_EOL,
            FILE_APPEND
        );
    }

    // 6. Respuesta al lector
    responder([
        'ok'               => true,
        'registro_id'      => $registroId,
        'nombre'           => $alumno['nombre'],
        'grado'            => $alumno['grado'],
        'tipo'             => $tipo,
        'hora'             => $hora,
        'telegram_enviado' => $telegramEnviado,
        'telegram_error'   => $telegramError
    ]);

} catch (Throwable $error) {
    responder(['ok' => false, 'error' => $error->getMessage()], 500);
}

$conn->close();