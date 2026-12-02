<?php
header("Content-Type: application/json; charset=utf-8");

function responder($exito, $mensaje, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode(
        ["exito" => $exito, "mensaje" => $mensaje],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responder(false, "Método de solicitud no permitido.", 405);
}

require_once "../conexion.php";

$nombre = trim($_POST["nombre"] ?? "");
$telefono = trim($_POST["telefono"] ?? "");
$correo = trim($_POST["correo"] ?? "");
$corteNombre = trim($_POST["corte"] ?? "");
$fecha = trim($_POST["fecha"] ?? "");
$hora = trim($_POST["hora"] ?? "");

if ($nombre === "" || $telefono === "" || $corteNombre === "" ||
    $fecha === "" || $hora === "") {
    responder(false, "Completa tu nombre, teléfono, corte, fecha y horario.", 400);
}

if (mb_strlen($nombre) > 120 || mb_strlen($telefono) > 20 ||
    mb_strlen($correo) > 150) {
    responder(false, "Uno de los datos supera la longitud permitida.", 400);
}

if (!preg_match('/^[0-9+\-\s()]{10,20}$/', $telefono)) {
    responder(false, "Escribe un número de teléfono válido.", 400);
}

if ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    responder(false, "Escribe un correo electrónico válido.", 400);
}

$fechaObjeto = DateTime::createFromFormat("Y-m-d", $fecha);
if (!$fechaObjeto || $fechaObjeto->format("Y-m-d") !== $fecha ||
    $fecha < date("Y-m-d")) {
    responder(false, "Selecciona una fecha válida que no haya pasado.", 400);
}

$horariosPermitidos = [
    "09:00", "10:00", "11:00", "12:00", "13:00",
    "14:00", "15:00", "16:00", "17:00", "18:00"
];

if (!in_array($hora, $horariosPermitidos, true)) {
    responder(false, "Selecciona uno de los horarios disponibles.", 400);
}

try {
    $conexion->begin_transaction();

    // Obtener el identificador y precio del corte desde la base de datos.
    $consultaCorte = $conexion->prepare(
        "SELECT id_corte, precio FROM cortes WHERE nombre = ? AND activo = 1 LIMIT 1"
    );
    if (!$consultaCorte) {
        throw new Exception("No se pudo preparar la consulta del corte.");
    }

    $consultaCorte->bind_param("s", $corteNombre);
    $consultaCorte->execute();
    $resultadoCorte = $consultaCorte->get_result();
    $datosCorte = $resultadoCorte->fetch_assoc();
    $consultaCorte->close();

    if (!$datosCorte) {
        $conexion->rollback();
        responder(false, "El corte seleccionado no existe o está desactivado.", 404);
    }

    $idCorte = (int)$datosCorte["id_corte"];
    $precio = (float)$datosCorte["precio"];

    // Comprobar que el horario no tenga una cita activa.
    $consultaHorario = $conexion->prepare(
        "SELECT id_cita FROM citas
         WHERE fecha = ? AND hora = ? AND estado <> 'cancelada'
         LIMIT 1 FOR UPDATE"
    );
    if (!$consultaHorario) {
        throw new Exception("No se pudo comprobar la disponibilidad.");
    }

    $consultaHorario->bind_param("ss", $fecha, $hora);
    $consultaHorario->execute();
    $resultadoHorario = $consultaHorario->get_result();
    $horarioOcupado = $resultadoHorario->num_rows > 0;
    $consultaHorario->close();

    if ($horarioOcupado) {
        $conexion->rollback();
        responder(false, "Ese horario ya está ocupado. Elige otro, por favor.", 409);
    }

    // Crear o actualizar al cliente usando el teléfono como identificador.
    $guardarCliente = $conexion->prepare(
        "INSERT INTO clientes (nombre, telefono, correo)
         VALUES (?, ?, NULLIF(?, ''))
         ON DUPLICATE KEY UPDATE
            nombre = VALUES(nombre),
            correo = VALUES(correo)"
    );
    if (!$guardarCliente) {
        throw new Exception("No se pudo preparar el registro del cliente.");
    }

    $guardarCliente->bind_param("sss", $nombre, $telefono, $correo);
    $guardarCliente->execute();
    $guardarCliente->close();

    $buscarCliente = $conexion->prepare(
        "SELECT id_cliente FROM clientes WHERE telefono = ? LIMIT 1"
    );
    $buscarCliente->bind_param("s", $telefono);
    $buscarCliente->execute();
    $resultadoCliente = $buscarCliente->get_result();
    $datosCliente = $resultadoCliente->fetch_assoc();
    $buscarCliente->close();

    if (!$datosCliente) {
        throw new Exception("No se pudo recuperar el registro del cliente.");
    }

    $idCliente = (int)$datosCliente["id_cliente"];

    // Registrar la cita como pendiente. El precio se toma de la tabla cortes.
    $guardarCita = $conexion->prepare(
        "INSERT INTO citas (id_cliente, id_corte, fecha, hora, precio, estado)
         VALUES (?, ?, ?, ?, ?, 'pendiente')"
    );
    if (!$guardarCita) {
        throw new Exception("No se pudo preparar el registro de la cita.");
    }

    $guardarCita->bind_param("iissd", $idCliente, $idCorte, $fecha, $hora, $precio);
    $guardarCita->execute();
    $guardarCita->close();

    $conexion->commit();
    responder(true, "¡Tu cita fue registrada! Está pendiente de confirmación.");

} catch (Throwable $error) {
    if (isset($conexion) && $conexion instanceof mysqli) {
        $conexion->rollback();
    }

    error_log("Error al guardar cita: " . $error->getMessage());
    responder(false, "Ocurrió un error al guardar la cita. Inténtalo nuevamente.", 500);
}
?>
