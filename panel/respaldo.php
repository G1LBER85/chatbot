<?php

require_once __DIR__ . '/login/php/inicio/auth.php';
require_once __DIR__ . '/../conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ============================================================
   CONFIGURACIÓN — ajusta estas rutas a tu equipo
   ============================================================ */
// Carpeta sincronizada con Google Drive (app "Google Drive para escritorio")
const DESTINO_DRIVE = 'G:\\Mi unidad\\Respaldos ChecaBot';

// Disco duro externo (cambia la letra por la que le asigne Windows)
const DESTINO_DISCO = 'E:\\Respaldos ChecaBot';

// mysqldump de XAMPP (si no existe, se usa un respaldo hecho en PHP)
const MYSQLDUMP = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';

const DB_NOMBRE = 'checabot';

// Días que se conservan las copias locales en panel/respaldos/
const DIAS_CONSERVAR_LOCAL = 30;

/* ============================================================
   FUNCIONES
   ============================================================ */
function volver(bool $ok, string $msg): void
{
    $_SESSION['respaldo_flash'] = ['ok' => $ok, 'msg' => $msg];
    header('Location: dashboard.php');
    exit;
}

function carpetaBase(): string
{
    $base = __DIR__ . DIRECTORY_SEPARATOR . 'respaldos';
    if (!is_dir($base)) {
        mkdir($base, 0775, true);
    }
    // Evita que los .sql se puedan abrir desde el navegador
    $ht = $base . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        file_put_contents($ht, "Require all denied\n");
    }
    return $base;
}

function volcarConPhp(mysqli $conn, string $archivo): void
{
    $fh = fopen($archivo, 'w');
    if (!$fh) {
        throw new Exception('No se pudo crear el archivo de respaldo.');
    }

    fwrite($fh, "-- Respaldo " . DB_NOMBRE . " - " . date('Y-m-d H:i:s') . "\n");
    fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $tablas = $conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    while ($t = $tablas->fetch_array()) {
        $tabla = $t[0];
        $crear = $conn->query("SHOW CREATE TABLE `$tabla`")->fetch_assoc()['Create Table'];
        fwrite($fh, "DROP TABLE IF EXISTS `$tabla`;\n$crear;\n\n");

        $res   = $conn->query("SELECT * FROM `$tabla`", MYSQLI_USE_RESULT);
        $cols  = null;
        $lote  = [];

        while ($f = $res->fetch_assoc()) {
            if ($cols === null) {
                $cols = '`' . implode('`,`', array_keys($f)) . '`';
            }
            $vals = array_map(
                fn($v) => $v === null ? 'NULL' : "'" . $conn->real_escape_string($v) . "'",
                array_values($f)
            );
            $lote[] = '(' . implode(',', $vals) . ')';

            if (count($lote) >= 100) {
                fwrite($fh, "INSERT INTO `$tabla` ($cols) VALUES\n" . implode(",\n", $lote) . ";\n");
                $lote = [];
            }
        }
        $res->free();

        if ($lote) {
            fwrite($fh, "INSERT INTO `$tabla` ($cols) VALUES\n" . implode(",\n", $lote) . ";\n");
        }
        fwrite($fh, "\n");
    }

    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);
}

function generarRespaldo(mysqli $conn): array
{
    $fecha = date('Y-m-d');
    $hora  = date('H-i-s');

    $dir = carpetaBase() . DIRECTORY_SEPARATOR . $fecha;
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new Exception('No se pudo crear la carpeta local de respaldos.');
    }

    $archivo = $dir . DIRECTORY_SEPARATOR . DB_NOMBRE . "_{$fecha}_{$hora}.sql";
    $ok = false;

    // 1) Intento con mysqldump
    if (is_file(MYSQLDUMP) && function_exists('exec')) {
        $cmd = '"' . MYSQLDUMP . '" --host=127.0.0.1 --user=root --routines --single-transaction'
             . ' --default-character-set=utf8mb4 --result-file="' . $archivo . '" ' . DB_NOMBRE . ' 2>&1';
        exec($cmd, $salida, $codigo);
        $ok = ($codigo === 0 && is_file($archivo) && filesize($archivo) > 0);
    }

    // 2) Respaldo alterno en PHP
    if (!$ok) {
        volcarConPhp($conn, $archivo);
    }

    return [$archivo, $fecha];
}

function copiarA(string $baseDestino, string $archivo, string $fecha): string
{
    if (preg_match('/^[A-Za-z]:\\\\/', $baseDestino)) {
        $unidad = substr($baseDestino, 0, 3);
        if (!is_dir($unidad)) {
            throw new Exception("No se detecta la unidad $unidad. ¿Está conectada?");
        }
    }

    $dir = $baseDestino . DIRECTORY_SEPARATOR . $fecha;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        throw new Exception("No se pudo crear la carpeta $dir");
    }

    $destino = $dir . DIRECTORY_SEPARATOR . basename($archivo);
    if (!@copy($archivo, $destino)) {
        throw new Exception("No se pudo copiar el respaldo a $destino");
    }
    return $destino;
}

function limpiarLocales(): void
{
    $limite = time() - (DIAS_CONSERVAR_LOCAL * 86400);
    foreach (glob(carpetaBase() . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) as $carpeta) {
        if (filemtime($carpeta) < $limite) {
            foreach (glob($carpeta . DIRECTORY_SEPARATOR . '*') as $f) {
                @unlink($f);
            }
            @rmdir($carpeta);
        }
    }
}

/* ============================================================
   VALIDACIONES
   ============================================================ */
$permisos = $_SESSION['correo']['permisos'] ?? 'todo';
$lista    = explode(',', $permisos);
if ($permisos !== 'todo' && !in_array('todo', $lista, true) && !in_array('respaldo', $lista, true)) {
    http_response_code(403);
    exit('No tienes permiso para esta acción.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    volver(false, 'Método no permitido.');
}

if (!hash_equals($_SESSION['csrf_respaldo'] ?? '', $_POST['csrf'] ?? '')) {
    volver(false, 'Sesión inválida. Recarga la página e inténtalo de nuevo.');
}

$accion = $_POST['accion'] ?? '';
if (!in_array($accion, ['drive', 'disco', 'descargar'], true)) {
    volver(false, 'Acción no válida.');
}

/* ============================================================
   EJECUCIÓN
   ============================================================ */
set_time_limit(300);

try {
    [$archivo, $fecha] = generarRespaldo($conn);
    limpiarLocales();
} catch (Throwable $e) {
    volver(false, 'Error al generar el respaldo: ' . $e->getMessage());
}

if ($accion === 'descargar') {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($archivo) . '"');
    header('Content-Length: ' . filesize($archivo));
    readfile($archivo);
    exit;
}

$nombre = basename($archivo);

try {
    if ($accion === 'drive') {
        copiarA(DESTINO_DRIVE, $archivo, $fecha);
        volver(true, "Respaldo $nombre guardado en la carpeta de Drive (se sube a la nube al sincronizar).");
    }
    copiarA(DESTINO_DISCO, $archivo, $fecha);
    volver(true, "Respaldo $nombre guardado en el disco duro.");
} catch (Throwable $e) {
    volver(false, $e->getMessage() . " — El respaldo sí se creó localmente en panel/respaldos/$fecha/.");
}
