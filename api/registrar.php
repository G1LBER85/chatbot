<?php
require_once __DIR__ . '/../telegram/config.php';   // TELEGRAM_TOKEN desde la BD
require_once __DIR__ . '/../conexion.php';

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('America/Mexico_City');

if (!$conn) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de conexión: ' . mysqli_connect_error()], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $datos = json_decode(file_get_contents('php://input'), true);

    if (!is_array($datos)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'La solicitud no contiene un JSON válido'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $codigo = trim($datos['CURP'] ?? '');

    if ($codigo === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Código QR vacío'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 1. Buscar alumno activo por CURP
    $stmtAlumno = $conn->prepare("SELECT id, nombre, grado, grupo, tutor_chat_id FROM alumnos WHERE CURP = ? AND activo = 1 LIMIT 1");
    if (!$stmtAlumno) throw new Exception('Error preparando búsqueda: ' . $conn->error);
    $stmtAlumno->bind_param('s', $codigo);
    $stmtAlumno->execute();
    $alumno = $stmtAlumno->get_result()->fetch_assoc();
    $stmtAlumno->close();

    if (!$alumno) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Alumno no encontrado', 'codigo' => $codigo], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $alumnoId = (int) $alumno['id'];

    // 2. Evitar lecturas duplicadas en menos de 5 segundos
    $stmtDuplicado = $conn->prepare("SELECT id FROM registros WHERE alumno_id = ? AND fecha_hora >= DATE_SUB(NOW(), INTERVAL 5 SECOND) LIMIT 1");
    if (!$stmtDuplicado) throw new Exception('Error preparando validación: ' . $conn->error);
    $stmtDuplicado->bind_param('i', $alumnoId);
    $stmtDuplicado->execute();
    $duplicado = $stmtDuplicado->get_result()->fetch_assoc();
    $stmtDuplicado->close();

    if ($duplicado) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'El código fue leído nuevamente demasiado rápido'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. Determinar entrada o salida (último movimiento del día)
    $stmtUltimo = $conn->prepare("
        SELECT tipo, fecha_hora FROM registros
        WHERE alumno_id = ? AND fecha_hora >= CURDATE() AND fecha_hora < CURDATE() + INTERVAL 1 DAY
        ORDER BY id DESC LIMIT 1
    ");
    if (!$stmtUltimo) throw new Exception('Error preparando consulta de último movimiento: ' . $conn->error);
    $stmtUltimo->bind_param('i', $alumnoId);
    $stmtUltimo->execute();
    $ultimoRegistro = $stmtUltimo->get_result()->fetch_assoc();
    $stmtUltimo->close();

    if ($ultimoRegistro && $ultimoRegistro['tipo'] === 'entrada') {
        if ((time() - strtotime($ultimoRegistro['fecha_hora'])) < 10) {
            http_response_code(429);
            echo json_encode([
                'ok' => false,
                'bloqueado' => true,
                'error' => 'El alumno no puede escanear salida antes de 30 minutos desde su entrada'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // Sin registros hoy o último = salida -> entrada; último = entrada -> salida
    $tipo = (!$ultimoRegistro || $ultimoRegistro['tipo'] === 'salida') ? 'entrada' : 'salida';

    // 4. Guardar el registro
    $stmtRegistro = $conn->prepare("INSERT INTO registros (alumno_id, tipo, fecha_hora, mostrado) VALUES (?, ?, NOW(), 0)");
    if (!$stmtRegistro) throw new Exception('Error preparando INSERT: ' . $conn->error);
    $stmtRegistro->bind_param('is', $alumnoId, $tipo);
    if (!$stmtRegistro->execute()) throw new Exception('Error al ejecutar INSERT: ' . $stmtRegistro->error);
    $registroId = $stmtRegistro->insert_id;
    $stmtRegistro->close();

    $hora = date('h:i A');

    // 5. Notificación por Telegram
    $telegramEnviado = false;
    $telegramError = null;
    $chatIdTutor = $alumno['tutor_chat_id'] ?? null;

    if (!empty($chatIdTutor)) {
        $emoji = $tipo === 'entrada' ? '✅' : '🚪';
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
            'timeout'       => 10,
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

    // 6. Respuesta al JavaScript
    echo json_encode([
        'ok'               => true,
        'registro_id'      => $registroId,
        'nombre'           => $alumno['nombre'],
        'grado'            => $alumno['grado'],
        'tipo'             => $tipo,
        'hora'             => $hora,
        'telegram_enviado' => $telegramEnviado,
        'telegram_error'   => $telegramError
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $error->getMessage()], JSON_UNESCAPED_UNICODE);
}

$conn->close();