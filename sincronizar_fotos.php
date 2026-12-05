<?php
/*
 * SINCRONIZAR FOTOS CON LA BASE DE DATOS
 * Recorre la carpeta fotos/ y, por cada archivo cuyo nombre sea una CURP,
 * guarda la ruta en el campo foto del alumno que tenga esa CURP.
 *
 * Uso: abrir en el navegador http://localhost/chatbot/sincronizar_fotos.php
 */
require __DIR__ . '/conexion.php';

header('Content-Type: text/plain; charset=utf-8');

$carpeta    = __DIR__ . '/fotos';
$extensiones = ['jpg', 'jpeg', 'png'];

if (!is_dir($carpeta)) {
    die("ERROR: no existe la carpeta fotos en " . __DIR__ . "\n");
}

// Buscar al alumno por su CURP (sin importar mayúsculas ni espacios)
$stmtBuscar = $conn->prepare("SELECT id FROM alumnos WHERE UPPER(TRIM(CURP)) = ? LIMIT 1");

// Guardar la ruta de la foto
$stmtActualizar = $conn->prepare("UPDATE alumnos SET foto = ? WHERE id = ?");

$actualizados  = 0;
$sinAlumno     = [];
$ignorados     = 0;
$curpsEnFotos  = [];

foreach (scandir($carpeta) as $archivo) {
    if ($archivo === '.' || $archivo === '..') {
        continue;
    }

    $ruta = $carpeta . '/' . $archivo;
    if (!is_file($ruta)) {
        continue;
    }

    $partes    = pathinfo($archivo);
    $extension = strtolower($partes['extension'] ?? '');

    if (!in_array($extension, $extensiones, true)) {
        $ignorados++;
        continue;
    }

    // La CURP es el nombre del archivo sin extensión
    $curp = strtoupper(trim($partes['filename']));
    $curpsEnFotos[] = $curp;

    $stmtBuscar->bind_param('s', $curp);
    $stmtBuscar->execute();
    $alumno = $stmtBuscar->get_result()->fetch_assoc();

    if (!$alumno) {
        $sinAlumno[] = $archivo;
        continue;
    }

    $rutaBD    = 'fotos/' . $archivo;
    $idAlumno  = (int) $alumno['id'];

    $stmtActualizar->bind_param('si', $rutaBD, $idAlumno);
    $stmtActualizar->execute();

    $actualizados++;
    echo "OK    {$curp}  ->  {$rutaBD}\n";
}

echo "\n==============================\n";
echo "Fotos asignadas:            {$actualizados}\n";
echo "Archivos sin alumno:        " . count($sinAlumno) . "\n";
echo "Archivos no válidos:        {$ignorados}\n";

if ($sinAlumno) {
    echo "\nArchivos que no coinciden con ninguna CURP:\n";
    foreach ($sinAlumno as $archivo) {
        echo "  - {$archivo}\n";
    }
}

// Alumnos que tienen CURP pero no encontraron foto
$resultado = $conn->query("SELECT nombre, CURP FROM alumnos WHERE CURP IS NOT NULL AND CURP <> ''");
$sinFoto = [];
while ($fila = $resultado->fetch_assoc()) {
    if (!in_array(strtoupper(trim($fila['CURP'])), $curpsEnFotos, true)) {
        $sinFoto[] = $fila['nombre'] . ' (' . $fila['CURP'] . ')';
    }
}

echo "\nAlumnos sin foto en la carpeta: " . count($sinFoto) . "\n";
foreach ($sinFoto as $linea) {
    echo "  - {$linea}\n";
}

$stmtBuscar->close();
$stmtActualizar->close();
$conn->close();