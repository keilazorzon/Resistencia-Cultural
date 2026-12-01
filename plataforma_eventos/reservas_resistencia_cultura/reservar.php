<?php
session_start();
require_once __DIR__ . "/config/conexion.php";

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }

if (!isset($_SESSION["id_usuario"])) {
    $id = filter_input(INPUT_GET, "id_evento", FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        header("Location: index.php");
    } else {
        header("Location: autenticacion/login.php?evento=" . $id);
    }
    exit;
}
if ($_SESSION["rol"] !== "asistente") {
    header("Location: " . ($_SESSION["rol"] === "admin" ? "administracion/index.php" : "organizador/index.php"));
    exit;
}
$id_evento = filter_input(INPUT_GET, "id_evento", FILTER_VALIDATE_INT);
if (!$id_evento || $id_evento < 1) {
    header("Location: index.php?error=evento_invalido");
    exit;
}
if (empty($_SESSION["csrf_reserva"])) {
    $_SESSION["csrf_reserva"] = bin2hex(random_bytes(32));
}

$consulta = $conexion->prepare("SELECT * FROM eventos WHERE id_evento = ? LIMIT 1");
$consulta->execute([$id_evento]);
$evento = $consulta->fetch(PDO::FETCH_ASSOC);
if (!$evento) {
    http_response_code(404);
    exit("El evento solicitado no existe.");
}
$mensaje = "";
$tipo_mensaje = "error";

if ($evento["estado"] !== "publicado") {
    $mensaje = "Este evento no está disponible para nuevas reservas.";
} elseif ($evento["fecha"] < date("Y-m-d")) {
    $mensaje = "Este evento ya pasó y no admite reservas.";
} elseif ((int)$evento["cupos_disponibles"] < 1) {
    $mensaje = "Este evento no tiene cupos disponibles.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $cantidad = filter_var($_POST["cantidad"] ?? null, FILTER_VALIDATE_INT);

    if (!hash_equals($_SESSION["csrf_reserva"], $token)) {
        $mensaje = "Formulario vencido. Actualizá la página e intentá nuevamente.";
    } elseif ($cantidad === false || $cantidad < 1 || $cantidad > 5) {
        $mensaje = "Seleccioná una cantidad válida, entre 1 y 5.";
    } else {
        try {
            $conexion->beginTransaction();

            $bloqueo = $conexion->prepare(
                "SELECT id_evento, fecha, estado, cupos_disponibles
                 FROM eventos WHERE id_evento = ? FOR UPDATE"
            );
            $bloqueo->execute([$id_evento]);
            $actual = $bloqueo->fetch(PDO::FETCH_ASSOC);

            if (!$actual || $actual["estado"] !== "publicado" ||
                $actual["fecha"] < date("Y-m-d")) {
                throw new Exception("El evento ya no está disponible.");
            }
            if ((int)$actual["cupos_disponibles"] < $cantidad) {
                throw new Exception("No hay suficientes cupos. Disponibles: " . (int)$actual["cupos_disponibles"] . ".");
            }

            $buscar = $conexion->prepare(
                "SELECT id_reserva, estado FROM reservas
                 WHERE id_usuario = ? AND id_evento = ? FOR UPDATE"
            );
            $buscar->execute([$_SESSION["id_usuario"], $id_evento]);
            $reservaExistente = $buscar->fetch(PDO::FETCH_ASSOC);

            if ($reservaExistente && $reservaExistente["estado"] === "confirmada") {
                throw new Exception("Ya tenés una reserva confirmada para este evento. Podés consultarla en Mis reservas.");
            }

            if ($reservaExistente) {
                $id_reserva = (int)$reservaExistente["id_reserva"];
                $actualizar = $conexion->prepare(
                    "UPDATE reservas SET cantidad = ?, estado = 'confirmada', fecha_reserva = CURRENT_TIMESTAMP
                     WHERE id_reserva = ?"
                );
                $actualizar->execute([$cantidad, $id_reserva]);
            } else {
                $insertar = $conexion->prepare(
                    "INSERT INTO reservas (id_usuario, id_evento, cantidad, estado)
                     VALUES (?, ?, ?, 'confirmada')"
                );
                $insertar->execute([$_SESSION["id_usuario"], $id_evento, $cantidad]);
                $id_reserva = (int)$conexion->lastInsertId();
            }

            $descontar = $conexion->prepare(
                "UPDATE eventos SET cupos_disponibles = cupos_disponibles - ?
                 WHERE id_evento = ? AND cupos_disponibles >= ?"
            );
            $descontar->execute([$cantidad, $id_evento, $cantidad]);
            if ($descontar->rowCount() !== 1) {
                throw new Exception("No se pudieron reservar esos cupos. Volvé a intentarlo.");
            }

            // Los tickets anteriores cancelados se conservan como historial.
            $crearTicket = $conexion->prepare(
                "INSERT INTO tickets (id_reserva, codigo, estado) VALUES (?, ?, 'vigente')"
            );
            for ($i = 0; $i < $cantidad; $i++) {
                $crearTicket->execute([$id_reserva, strtoupper(bin2hex(random_bytes(8)))]);
            }

            $conexion->commit();
            header("Location: mis_reservas.php?reserva=ok");
            exit;
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) $conexion->rollBack();
            $mensaje = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reservar entradas | Resistencia Cultura</title>
<link rel="stylesheet" href="assets/css/estilos.css">
<style>
.reserva-panel{max-width:760px;margin:40px auto;padding:28px;background:#fff;border-radius:14px;box-shadow:0 5px 22px #00000018}
.reserva-panel img{width:100%;max-height:330px;object-fit:cover;border-radius:10px}
.reserva-panel label{display:block;margin:18px 0 7px;font-weight:bold}
.reserva-panel select{padding:12px;width:100%;max-width:220px;border:1px solid #bbb;border-radius:7px}
.alerta{padding:13px;border-radius:8px;background:#ffe8e8;color:#8b0000;margin:15px 0}
</style>
</head>
<body>
<header><nav class="navbar"><div class="logos"><h2>RESISTENCIA <span>CULTURA</span></h2></div>
<div class="menu"><a href="index.php">Inicio</a><a href="mis_reservas.php">Mis reservas</a><a href="autenticacion/logout.php">Cerrar sesión</a></div></nav></header>
<main class="seccion">
<div class="reserva-panel">
<h1>Reservar entradas</h1>
<?php if ($mensaje !== ""): ?><div class="alerta"><?= h($mensaje) ?></div><?php endif; ?>
<?php if (!empty($evento["imagen"])): ?>
<img src="uploads/eventos/<?= rawurlencode(basename($evento["imagen"])) ?>" alt="<?= h($evento["titulo"]) ?>">
<?php endif; ?>
<h2><?= h($evento["titulo"]) ?></h2>
<p><?= nl2br(h($evento["descripcion"])) ?></p>
<p><strong>Fecha:</strong> <?= date("d/m/Y", strtotime($evento["fecha"])) ?></p>
<p><strong>Hora:</strong> <?= h(substr($evento["hora"], 0, 5)) ?></p>
<p><strong>Lugar:</strong> <?= h($evento["ubicacion"]) ?></p>
<p><strong>Cupos disponibles:</strong> <?= (int)$evento["cupos_disponibles"] ?></p>
<?php if ($evento["estado"] === "publicado" && $evento["fecha"] >= date("Y-m-d") && (int)$evento["cupos_disponibles"] > 0 && $mensaje === ""): ?>
<form method="POST">
<input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_reserva"]) ?>">
<label for="cantidad">Cantidad de entradas (máximo 5)</label>
<select id="cantidad" name="cantidad" required>
<?php for ($i=1; $i<=min(5,(int)$evento["cupos_disponibles"]); $i++): ?>
<option value="<?= $i ?>"><?= $i ?> <?= $i === 1 ? "entrada" : "entradas" ?></option>
<?php endfor; ?>
</select>
<p>La entrada es gratuita. Al confirmar se emitirán tickets individuales.</p>
<button type="submit" class="boton">CONFIRMAR RESERVA</button>
</form>
<?php endif; ?>
<p><a href="index.php#eventos">Volver a eventos</a></p>
</div>
</main>
</body>
</html>
