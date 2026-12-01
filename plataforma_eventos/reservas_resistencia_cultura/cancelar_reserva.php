<?php
session_start();
require_once __DIR__ . "/config/conexion.php";

if (!isset($_SESSION["id_usuario"]) || $_SESSION["rol"] !== "asistente") {
    header("Location: autenticacion/login.php"); exit;
}
$id_reserva = filter_input(INPUT_POST, "id_reserva", FILTER_VALIDATE_INT);
$token = $_POST["csrf_token"] ?? "";
if ($_SERVER["REQUEST_METHOD"] !== "POST" || !$id_reserva ||
    empty($_SESSION["csrf_cancelar"]) ||
    !hash_equals($_SESSION["csrf_cancelar"], $token)) {
    header("Location: mis_reservas.php?error=solicitud"); exit;
}

try {
    $conexion->beginTransaction();
    $q = $conexion->prepare(
        "SELECT r.id_reserva, r.id_evento, r.cantidad, r.estado, e.fecha, e.estado AS estado_evento
         FROM reservas r INNER JOIN eventos e ON e.id_evento = r.id_evento
         WHERE r.id_reserva = ? AND r.id_usuario = ? FOR UPDATE"
    );
    $q->execute([$id_reserva, $_SESSION["id_usuario"]]);
    $r = $q->fetch(PDO::FETCH_ASSOC);

    if (!$r || $r["estado"] !== "confirmada") {
        throw new Exception("La reserva no existe o ya fue cancelada.");
    }
    if ($r["fecha"] < date("Y-m-d") || $r["estado_evento"] !== "publicado") {
        throw new Exception("No se puede cancelar esta reserva desde aquí.");
    }

    $u = $conexion->prepare("UPDATE reservas SET estado = 'cancelada' WHERE id_reserva = ?");
    $u->execute([$id_reserva]);
    $t = $conexion->prepare("UPDATE tickets SET estado = 'cancelado' WHERE id_reserva = ? AND estado = 'vigente'");
    $t->execute([$id_reserva]);
    $e = $conexion->prepare(
        "UPDATE eventos SET cupos_disponibles = LEAST(cupo_maximo, cupos_disponibles + ?)
         WHERE id_evento = ?"
    );
    $e->execute([(int)$r["cantidad"], (int)$r["id_evento"]]);

    $conexion->commit();
    header("Location: mis_reservas.php?cancelada=1"); exit;
} catch (Throwable $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    header("Location: mis_reservas.php?error=cancelacion"); exit;
}
