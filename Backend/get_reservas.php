<?php
// Configura la respuesta en formato JSON con codificación UTF-8
header("Content-Type: application/json; charset=utf-8");

// Incluye la conexión PDO ($pdo) a la base de datos salon_eventos_syl
require_once "conexion.php";

// Obtiene los parámetros 'mes' y 'anio' enviados por GET (por defecto mes y año actuales)
$mes = isset($_GET['mes']) ? intval($_GET['mes']) : intval(date('m'));
$anio = isset($_GET['anio']) ? intval($_GET['anio']) : intval(date('Y'));

// Valida que el mes esté en un rango válido (1 a 12) y el año sea razonable
if ($mes < 1 || $mes > 12 || $anio < 2000 || $anio > 2100) {
    echo json_encode([
        "status" => "error",
        "message" => "Parámetros de mes o año inválidos."
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    // Consulta las reservas del mes y año indicados junto con el nombre del salón y datos del cliente
    $sql = "SELECT 
                r.id_reserva,
                r.id_salon,
                s.nombre AS salon_nombre,
                r.id_cliente,
                c.nombre AS cliente_nombre,
                c.apellido AS cliente_apellido,
                r.fecha_evento,
                r.hora_inicio,
                r.hora_fin,
                r.cantidad_invitados,
                r.monto_total,
                r.estado
            FROM reserva r
            INNER JOIN salon s ON r.id_salon = s.id_salon
            INNER JOIN cliente c ON r.id_cliente = c.id_cliente
            WHERE MONTH(r.fecha_evento) = ?
              AND YEAR(r.fecha_evento) = ?
            ORDER BY r.fecha_evento ASC, r.hora_inicio ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$mes, $anio]);
    $reservas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Devuelve el listado en el formato esperado por API.js
    echo json_encode([
        "status" => "success",
        "data" => $reservas
    ], JSON_UNESCAPED_UNICODE);

} catch (\PDOException $e) {
    // Devuelve error en JSON si falla la consulta en la base de datos
    echo json_encode([
        "status" => "error",
        "message" => "Error al consultar las reservas: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>