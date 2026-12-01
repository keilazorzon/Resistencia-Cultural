<?php
session_start();
require_once __DIR__ . "/config/conexion.php";
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
if (!isset($_SESSION["id_usuario"])) {
    header("Location: autenticacion/login.php"); exit;
}
if ($_SESSION["rol"] !== "asistente") {
    header("Location: " . ($_SESSION["rol"] === "admin" ? "administracion/index.php" : "organizador/index.php")); exit;
}
if (empty($_SESSION["csrf_cancelar"])) $_SESSION["csrf_cancelar"] = bin2hex(random_bytes(32));

$sql = "SELECT r.id_reserva, r.cantidad, r.fecha_reserva, r.estado AS estado_reserva,
               e.id_evento, e.titulo, e.fecha, e.hora, e.ubicacion, e.estado AS estado_evento,
               t.id_ticket, t.codigo, t.estado AS estado_ticket,
               a.id_asistencia
        FROM reservas r
        INNER JOIN eventos e ON e.id_evento = r.id_evento
        LEFT JOIN tickets t ON t.id_reserva = r.id_reserva
        LEFT JOIN asistencias a ON a.id_ticket = t.id_ticket
        WHERE r.id_usuario = ?
        ORDER BY r.fecha_reserva DESC, r.id_reserva DESC, t.id_ticket ASC";
$consulta = $conexion->prepare($sql);
$consulta->execute([$_SESSION["id_usuario"]]);
$filas = $consulta->fetchAll(PDO::FETCH_ASSOC);
$reservas = [];
foreach ($filas as $f) {
    $id = (int)$f["id_reserva"];
    if (!isset($reservas[$id])) $reservas[$id] = ["datos"=>$f, "tickets"=>[]];
    if ($f["id_ticket"] !== null) $reservas[$id]["tickets"][] = $f;
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mis reservas | Resistencia Cultura</title><link rel="stylesheet" href="assets/css/estilos.css">
<style>
.reservas-wrap{max-width:1000px;margin:35px auto;padding:20px}
.reserva-card{background:#fff;border-radius:12px;padding:22px;margin:18px 0;box-shadow:0 4px 16px #00000012}
.ticket{border:1px dashed #777;border-radius:8px;padding:12px;margin:10px 0;overflow-wrap:anywhere}
.estado{font-weight:bold;text-transform:uppercase}
</style></head>
<body>
<header><nav class="navbar"><div class="logos"><h2>RESISTENCIA <span>CULTURA</span></h2></div>
<div class="menu"><a href="index.php">Inicio</a><a href="mis_reservas.php">Mis reservas</a><a href="autenticacion/logout.php">Cerrar sesión</a></div></nav></header>
<main class="seccion"><div class="reservas-wrap">
<h1>Mis reservas</h1>
<?php if (isset($_GET["reserva"]) && $_GET["reserva"] === "ok"): ?><p class="mensaje-exito">¡Reserva confirmada! Tus tickets ya están disponibles.</p><?php endif; ?>
<?php if (isset($_GET["cancelada"])): ?><p class="mensaje-exito">La reserva fue cancelada.</p><?php endif; ?>
<?php if (!$reservas): ?><p>Todavía no tenés reservas. <a href="index.php#eventos">Explorá los próximos eventos.</a></p><?php endif; ?>
<?php foreach ($reservas as $r): $d=$r["datos"]; ?>
<section class="reserva-card">
<h2><?= h($d["titulo"]) ?></h2>
<p><strong>Fecha:</strong> <?= date("d/m/Y", strtotime($d["fecha"])) ?> · <strong>Hora:</strong> <?= h(substr($d["hora"],0,5)) ?></p>
<p><strong>Lugar:</strong> <?= h($d["ubicacion"]) ?></p>
<p><strong>Entradas:</strong> <?= (int)$d["cantidad"] ?></p>
<p>Estado de reserva: <span class="estado"><?= h($d["estado_reserva"]) ?></span></p>
<?php foreach ($r["tickets"] as $t): ?>
<div class="ticket">
<strong>Ticket #<?= (int)$t["id_ticket"] ?></strong><br>
Código: <strong><?= h($t["codigo"]) ?></strong><br>
Estado: <?= h($t["estado_ticket"]) ?>
<?php if ($t["id_asistencia"]): ?> · Asistencia registrada<?php endif; ?>
</div>
<?php endforeach; ?>
<?php if ($d["estado_reserva"] === "confirmada" && $d["estado_evento"] === "publicado" && $d["fecha"] >= date("Y-m-d")): ?>
<form method="POST" action="cancelar_reserva.php" onsubmit="return confirm('¿Querés cancelar esta reserva?');">
<input type="hidden" name="id_reserva" value="<?= (int)$d["id_reserva"] ?>">
<input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_cancelar"]) ?>">
<button type="submit" class="boton">CANCELAR RESERVA</button>
</form>
<?php endif; ?>
</section>
<?php endforeach; ?>
</div></main>
</body></html>
