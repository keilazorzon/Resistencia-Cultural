<?php
session_start();
require_once __DIR__ . "/../config/conexion.php";
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }

if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../autenticacion/login.php"); exit;
}
if (($_SESSION["rol"] ?? "") !== "organizador") {
    header("Location: ../index.php?acceso=denegado"); exit;
}
if (empty($_SESSION["csrf_ticket"])) $_SESSION["csrf_ticket"] = bin2hex(random_bytes(32));
$mensaje = "";
$exito = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $codigo = strtoupper(trim($_POST["codigo"] ?? ""));
    if (!hash_equals($_SESSION["csrf_ticket"], $token)) {
        $mensaje = "Formulario vencido. Actualizá la página.";
    } elseif ($codigo === "") {
        $mensaje = "Ingresá el código del ticket.";
    } else {
        try {
            $conexion->beginTransaction();
            $q = $conexion->prepare(
                "SELECT t.id_ticket, t.id_reserva, t.estado AS estado_ticket,
                        r.id_evento, r.estado AS estado_reserva, e.titulo, e.estado AS estado_evento
                 FROM tickets t
                 INNER JOIN reservas r ON r.id_reserva = t.id_reserva
                 INNER JOIN eventos e ON e.id_evento = r.id_evento
                 WHERE t.codigo = ? FOR UPDATE"
            );
            $q->execute([$codigo]);
            $ticket = $q->fetch(PDO::FETCH_ASSOC);

            if (!$ticket) {
                throw new Exception("No se encontró un ticket con ese código.");
            }
            if ($ticket["estado_ticket"] !== "vigente" || $ticket["estado_reserva"] !== "confirmada") {
                throw new Exception("El ticket no está vigente o su reserva fue cancelada.");
            }
            if ($ticket["estado_evento"] !== "publicado") {
                throw new Exception("El evento no está habilitado para registrar asistencias.");
            }

            $ya = $conexion->prepare("SELECT id_asistencia FROM asistencias WHERE id_ticket = ?");
            $ya->execute([$ticket["id_ticket"]]);
            if ($ya->fetch()) {
                throw new Exception("Este ticket ya fue utilizado. No se puede registrar dos veces.");
            }

            $insert = $conexion->prepare(
                "INSERT INTO asistencias (id_ticket, id_organizador) VALUES (?, ?)"
            );
            $insert->execute([$ticket["id_ticket"], $_SESSION["id_usuario"]]);
            $update = $conexion->prepare("UPDATE tickets SET estado = 'utilizado' WHERE id_ticket = ?");
            $update->execute([$ticket["id_ticket"]]);
            $conexion->commit();
            $mensaje = "Asistencia registrada correctamente para: " . $ticket["titulo"];
            $exito = true;
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) $conexion->rollBack();
            $mensaje = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Validar tickets | Resistencia Cultura</title><link rel="stylesheet" href="../assets/css/estilos.css">
<style>.validador{max-width:620px;margin:45px auto;background:#fff;padding:28px;border-radius:12px;box-shadow:0 4px 18px #0002}.validador input{width:100%;padding:13px;margin:10px 0 20px;box-sizing:border-box}.resultado{padding:13px;border-radius:8px;background:<?= $exito ? "'#e3f7e8'" : "'#ffe8e8'" ?>}</style>
</head><body>
<header><nav class="navbar"><div class="logos"><h2>RESISTENCIA <span>CULTURA</span></h2></div><div class="menu"><a href="index.php">Panel organizador</a><a href="../autenticacion/logout.php">Cerrar sesión</a></div></nav></header>
<main class="seccion"><div class="validador">
<h1>Validar entrada</h1><p>Ingresá el código del ticket para registrar la asistencia.</p>
<?php if ($mensaje): ?><p class="resultado"><?= h($mensaje) ?></p><?php endif; ?>
<form method="POST">
<input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_ticket"]) ?>">
<label for="codigo">Código del ticket</label>
<input id="codigo" name="codigo" type="text" required maxlength="64" autocomplete="off">
<button type="submit" class="boton">VALIDAR TICKET</button>
</form></div></main></body></html>
